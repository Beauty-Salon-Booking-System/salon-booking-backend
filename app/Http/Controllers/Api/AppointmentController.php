<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Stylist;
use App\Models\WorkingHour;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AppointmentController extends Controller
{
    private const ALLOWED_TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['checked_in', 'cancelled', 'no_show'],
        'checked_in' => ['in_service', 'cancelled'],
        'in_service' => ['completed'],
        'completed' => [],
        'cancelled' => [],
        'no_show' => [],
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Appointment::with(['customer', 'stylist', 'service']);

        if ($user->role === 'customer') {
            $customer = Customer::where('user_id', $user->user_id)->first();
            $query->where('customer_id', $customer?->customer_id ?? 0);
        } elseif ($user->role === 'stylist') {
            $stylist = Stylist::where('user_id', $user->user_id)->first();
            $query->where('stylist_id', $stylist?->stylist_id ?? 0);
        }

        if ($request->filled('date')) {
            $query->whereDate('appointment_date', $request->date);
        }
        if ($request->filled('from')) {
            $query->whereDate('appointment_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('appointment_date', '<=', $request->to);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('stylist_id') && in_array($user->role, ['admin', 'receptionist'], true)) {
            $query->where('stylist_id', $request->stylist_id);
        }
        if ($request->filled('customer_id') && in_array($user->role, ['admin', 'receptionist'], true)) {
            $query->where('customer_id', $request->customer_id);
        }

        $perPage = (int) $request->input('per_page', 15);
        $paginated = $query->orderByDesc('appointment_date')->orderBy('start_time')->paginate($perPage);

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    public function show(Request $request, $id)
    {
        $appointment = Appointment::with(['customer', 'stylist', 'service', 'payment'])->find($id);
        if (!$appointment) {
            return response()->json(['message' => 'Appointment not found.'], 404);
        }

        if (!$this->canViewAppointment($request->user(), $appointment)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json(['data' => $appointment, 'message' => 'OK']);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $rules = [
            'stylist_id' => 'required|integer|exists:stylists,stylist_id',
            'service_id' => 'required|integer|exists:services,service_id',
            'appointment_date' => 'required|date_format:Y-m-d',
            'start_time' => 'required|date_format:H:i',
        ];
        if (in_array($user->role, ['admin', 'receptionist'], true)) {
            $rules['customer_id'] = 'required|integer|exists:customers,customer_id';
            $rules['status'] = 'nullable|in:pending,confirmed';
        }

        $validated = $request->validate($rules);

        if ($user->role === 'customer') {
            $customer = Customer::where('user_id', $user->user_id)->firstOrFail();
            $customerId = $customer->customer_id;
            $initialStatus = 'pending';
        } else {
            $customerId = $validated['customer_id'];
            $initialStatus = $validated['status'] ?? 'pending';
        }

        return DB::transaction(function () use ($validated, $customerId, $initialStatus, $user) {
            $service = Service::findOrFail($validated['service_id']);
            $stylist = Stylist::findOrFail($validated['stylist_id']);

            $startTime = $validated['start_time'];
            $endTime = Carbon::parse($validated['appointment_date'] . ' ' . $startTime)
                ->addMinutes($service->duration)
                ->format('H:i');

            $error = $this->validateSlotAvailability(
                $stylist,
                $service,
                $validated['appointment_date'],
                $startTime,
                $endTime
            );
            if ($error !== null) {
                return $error;
            }

            $appointment = Appointment::create([
                'customer_id' => $customerId,
                'stylist_id' => $stylist->stylist_id,
                'service_id' => $service->service_id,
                'created_by' => $user->user_id,
                'appointment_date' => $validated['appointment_date'],
                'start_time' => $startTime,
                'end_time' => $endTime,
                'status' => $initialStatus,
            ]);

            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->appointment_id,
                'old_status' => null,
                'new_status' => $initialStatus,
                'changed_by' => $user->user_id,
                'reason' => null,
                'changed_at' => now(),
            ]);

            return response()->json([
                'data' => $appointment,
                'message' => 'Appointment created',
            ], 201);
        });
    }

    public function confirm(Request $request, $id)
    {
        $appointment = Appointment::find($id);
        if (!$appointment) {
            return response()->json(['message' => 'Appointment not found.'], 404);
        }

        if ($appointment->status !== 'pending') {
            return response()->json([
                'message' => 'Only pending appointments can be confirmed.',
                'code' => 'INVALID_STATUS_TRANSITION',
            ], 409);
        }

        DB::transaction(function () use ($appointment, $request) {
            $oldStatus = $appointment->status;
            $appointment->update(['status' => 'confirmed']);

            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->appointment_id,
                'old_status' => $oldStatus,
                'new_status' => 'confirmed',
                'changed_by' => $request->user()->user_id,
                'reason' => null,
                'changed_at' => now(),
            ]);
        });

        return response()->json([
            'data' => ['appointment_id' => $appointment->appointment_id, 'status' => 'confirmed'],
            'message' => 'Appointment confirmed',
        ]);
    }

    public function reschedule(Request $request, $id)
    {
        $appointment = Appointment::with('service')->find($id);
        if (!$appointment) {
            return response()->json(['message' => 'Appointment not found.'], 404);
        }

        $user = $request->user();
        if ($user->role === 'customer') {
            $customer = Customer::where('user_id', $user->user_id)->first();
            if (!$customer || $appointment->customer_id !== $customer->customer_id) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            if ($this->isLessThanTwoHoursBeforeStart($appointment)) {
                return response()->json([
                    'message' => 'Customers cannot reschedule less than 2 hours before start time.',
                    'code' => 'CANCEL_TOO_LATE',
                ], 409);
            }
        }

        $validated = $request->validate([
            'appointment_date' => 'required|date_format:Y-m-d',
            'start_time' => 'required|date_format:H:i',
            'stylist_id' => 'required|integer|exists:stylists,stylist_id',
            'reason' => 'required|string',
        ]);

        return DB::transaction(function () use ($appointment, $validated, $user) {
            $stylist = Stylist::findOrFail($validated['stylist_id']);
            $service = $appointment->service;

            $startTime = $validated['start_time'];
            $endTime = Carbon::parse($validated['appointment_date'] . ' ' . $startTime)
                ->addMinutes($service->duration)
                ->format('H:i');

            $error = $this->validateSlotAvailability(
                $stylist,
                $service,
                $validated['appointment_date'],
                $startTime,
                $endTime,
                $appointment->appointment_id
            );
            if ($error !== null) {
                return $error;
            }

            $oldStatus = $appointment->status;
            $appointment->update([
                'appointment_date' => $validated['appointment_date'],
                'start_time' => $startTime,
                'end_time' => $endTime,
                'stylist_id' => $stylist->stylist_id,
            ]);

            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->appointment_id,
                'old_status' => $oldStatus,
                'new_status' => $appointment->status,
                'changed_by' => $user->user_id,
                'reason' => 'Rescheduled: ' . $validated['reason'],
                'changed_at' => now(),
            ]);

            return response()->json([
                'data' => $appointment->fresh(),
                'message' => 'Appointment rescheduled',
            ]);
        });
    }

    public function cancel(Request $request, $id)
    {
        $appointment = Appointment::find($id);
        if (!$appointment) {
            return response()->json(['message' => 'Appointment not found.'], 404);
        }

        $user = $request->user();
        if ($user->role === 'customer') {
            $customer = Customer::where('user_id', $user->user_id)->first();
            if (!$customer || $appointment->customer_id !== $customer->customer_id) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            if ($this->isLessThanTwoHoursBeforeStart($appointment)) {
                return response()->json([
                    'message' => 'Customers cannot cancel less than 2 hours before start time.',
                    'code' => 'CANCEL_TOO_LATE',
                ], 409);
            }
        }

        if (!in_array('cancelled', self::ALLOWED_TRANSITIONS[$appointment->status] ?? [], true)) {
            return response()->json([
                'message' => 'Appointment cannot be cancelled from current status.',
                'code' => 'INVALID_STATUS_TRANSITION',
            ], 409);
        }

        $validated = $request->validate([
            'cancellation_reason' => 'required|string',
        ]);

        DB::transaction(function () use ($appointment, $validated, $user) {
            $oldStatus = $appointment->status;
            $appointment->update([
                'status' => 'cancelled',
                'cancellation_reason' => $validated['cancellation_reason'],
            ]);

            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->appointment_id,
                'old_status' => $oldStatus,
                'new_status' => 'cancelled',
                'changed_by' => $user->user_id,
                'reason' => $validated['cancellation_reason'],
                'changed_at' => now(),
            ]);
        });

        return response()->json([
            'data' => [
                'appointment_id' => $appointment->appointment_id,
                'status' => 'cancelled',
                'cancellation_reason' => $validated['cancellation_reason'],
            ],
            'message' => 'Appointment cancelled',
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $appointment = Appointment::find($id);
        if (!$appointment) {
            return response()->json(['message' => 'Appointment not found.'], 404);
        }

        $user = $request->user();
        if ($user->role === 'stylist') {
            $stylist = Stylist::where('user_id', $user->user_id)->first();
            if (!$stylist || $appointment->stylist_id !== $stylist->stylist_id) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
        }

        $validated = $request->validate([
            'status' => 'required|in:checked_in,in_service,completed,no_show',
            'reason' => 'nullable|string',
        ]);

        $allowed = self::ALLOWED_TRANSITIONS[$appointment->status] ?? [];
        if (!in_array($validated['status'], $allowed, true)) {
            return response()->json([
                'message' => 'Status transition not allowed.',
                'code' => 'INVALID_STATUS_TRANSITION',
            ], 409);
        }

        DB::transaction(function () use ($appointment, $validated, $user) {
            $oldStatus = $appointment->status;
            $appointment->update(['status' => $validated['status']]);

            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->appointment_id,
                'old_status' => $oldStatus,
                'new_status' => $validated['status'],
                'changed_by' => $user->user_id,
                'reason' => $validated['reason'] ?? null,
                'changed_at' => now(),
            ]);
        });

        return response()->json([
            'data' => [
                'appointment_id' => $appointment->appointment_id,
                'status' => $validated['status'],
            ],
            'message' => 'Status updated',
        ]);
    }

    public function history($id)
    {
        $appointment = Appointment::find($id);
        if (!$appointment) {
            return response()->json(['message' => 'Appointment not found.'], 404);
        }

        return response()->json([
            'data' => $appointment->history()->get(),
            'message' => 'OK',
        ]);
    }

    private function validateSlotAvailability(
        Stylist $stylist,
        Service $service,
        string $date,
        string $startTime,
        string $endTime,
        ?int $ignoreAppointmentId = null
    ) {
        // 1. Stylist offers the service
        if (!$stylist->services()->where('services.service_id', $service->service_id)->exists()) {
            return response()->json([
                'message' => 'Stylist does not offer the selected service.',
                'code' => 'STYLIST_NOT_OFFERING_SERVICE',
            ], 422);
        }

        // 2. Inside working hours (BR-03)
        $dayOfWeek = Carbon::parse($date)->dayOfWeek;
        $workingHour = WorkingHour::where('stylist_id', $stylist->stylist_id)
            ->where('day_of_week', $dayOfWeek)
            ->first();

        if (
            !$workingHour ||
            $workingHour->is_day_off ||
            $startTime < substr($workingHour->start_time, 0, 5) ||
            $endTime > substr($workingHour->end_time, 0, 5)
        ) {
            return response()->json([
                'message' => 'Selected time is outside stylist working hours.',
                'code' => 'OUTSIDE_WORKING_HOURS',
            ], 409);
        }

        // 3. Row lock + overlap check (BR-01)
        $existing = Appointment::where('stylist_id', $stylist->stylist_id)
            ->whereDate('appointment_date', $date)
            ->whereIn('status', ['confirmed', 'checked_in', 'in_service'])
            ->when($ignoreAppointmentId, fn ($q) => $q->where('appointment_id', '!=', $ignoreAppointmentId))
            ->lockForUpdate()
            ->get();

        $newStart = Carbon::parse($date . ' ' . $startTime);
        $newEnd = Carbon::parse($date . ' ' . $endTime);

        foreach ($existing as $appt) {
            $oldStart = Carbon::parse($date . ' ' . $appt->start_time);
            $oldEnd = Carbon::parse($date . ' ' . $appt->end_time);

            if ($newStart->lt($oldEnd) && $newEnd->gt($oldStart)) {
                return response()->json([
                    'message' => 'The stylist already has an appointment at this time.',
                    'code' => 'STYLIST_OVERLAP',
                    'errors' => ['start_time' => ['Time overlaps with an existing appointment.']],
                ], 409);
            }
        }

        return null;
    }

    private function isLessThanTwoHoursBeforeStart(Appointment $appointment): bool
    {
        $start = Carbon::parse($appointment->appointment_date->format('Y-m-d') . ' ' . $appointment->start_time);
        return now()->diffInMinutes($start, false) < 120;
    }

    private function canViewAppointment($user, Appointment $appointment): bool
    {
        if (in_array($user->role, ['admin', 'receptionist'], true)) {
            return true;
        }
        if ($user->role === 'stylist') {
            $stylist = Stylist::where('user_id', $user->user_id)->first();
            return $stylist && $appointment->stylist_id === $stylist->stylist_id;
        }
        if ($user->role === 'customer') {
            $customer = Customer::where('user_id', $user->user_id)->first();
            return $customer && $appointment->customer_id === $customer->customer_id;
        }
        return false;
    }
}
