<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $query = Payment::query();

        if ($request->filled('from')) {
            $query->whereDate('payment_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('payment_date', '<=', $request->to);
        }
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        $perPage = (int) $request->input('per_page', 15);
        $paginated = $query->orderByDesc('payment_id')->paginate($perPage);

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    public function show($id)
    {
        $payment = Payment::with('appointment')->find($id);
        if (!$payment) {
            return response()->json(['message' => 'Payment not found.'], 404);
        }

        return response()->json(['data' => $payment, 'message' => 'OK']);
    }

    public function store(Request $request, $id)
    {
        $appointment = Appointment::find($id);
        if (!$appointment) {
            return response()->json(['message' => 'Appointment not found.'], 404);
        }

        if (Payment::where('appointment_id', $appointment->appointment_id)->exists()) {
            return response()->json([
                'message' => 'Payment already recorded for this appointment.',
            ], 409);
        }

        if (!in_array($appointment->status, ['in_service', 'completed'], true)) {
            return response()->json([
                'message' => 'Appointment must be in_service or completed before recording payment.',
                'code' => 'INVALID_STATUS_TRANSITION',
            ], 409);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'payment_method' => 'required|in:cash,card,qr',
            'note' => 'nullable|string',
        ]);

        $payment = DB::transaction(function () use ($appointment, $validated, $request) {
            if ($appointment->status === 'in_service') {
                $appointment->update(['status' => 'completed']);
                AppointmentStatusHistory::create([
                    'appointment_id' => $appointment->appointment_id,
                    'old_status' => 'in_service',
                    'new_status' => 'completed',
                    'changed_by' => $request->user()->user_id,
                    'reason' => 'Completed upon payment',
                    'changed_at' => now(),
                ]);
            }

            return Payment::create([
                'appointment_id' => $appointment->appointment_id,
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'payment_status' => 'paid',
                'payment_date' => now(),
                'note' => $validated['note'] ?? null,
                'recorded_by' => $request->user()->user_id,
            ]);
        });

        return response()->json([
            'data' => $payment,
            'message' => 'Payment recorded',
        ], 201);
    }
}
