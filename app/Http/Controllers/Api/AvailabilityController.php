<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Stylist;
use App\Models\WorkingHour;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AvailabilityController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'service_id' => 'required|integer|exists:services,service_id',
            'stylist_id' => 'required|integer|exists:stylists,stylist_id',
            'date' => 'required|date_format:Y-m-d',
        ]);

        $service = Service::findOrFail($validated['service_id']);
        $stylist = Stylist::findOrFail($validated['stylist_id']);

        if (!$stylist->services()->where('services.service_id', $service->service_id)->exists()) {
            return response()->json([
                'message' => 'Stylist does not offer the selected service.',
                'code' => 'STYLIST_NOT_OFFERING_SERVICE',
            ], 422);
        }

        $dayOfWeek = Carbon::parse($validated['date'])->dayOfWeek;
        $workingHour = WorkingHour::where('stylist_id', $stylist->stylist_id)
            ->where('day_of_week', $dayOfWeek)
            ->first();

        if (!$workingHour || $workingHour->is_day_off) {
            return response()->json([
                'data' => [
                    'date' => $validated['date'],
                    'service_id' => $service->service_id,
                    'stylist_id' => $stylist->stylist_id,
                    'duration' => $service->duration,
                    'slots' => [],
                ],
                'message' => 'OK',
            ]);
        }

        // BR-05: cancelled and no_show free the slot; only confirmed, checked_in, in_service block
        $blocked = Appointment::where('stylist_id', $stylist->stylist_id)
            ->whereDate('appointment_date', $validated['date'])
            ->whereIn('status', ['confirmed', 'checked_in', 'in_service'])
            ->get(['start_time', 'end_time']);

        $workStart = Carbon::parse($validated['date'] . ' ' . $workingHour->start_time);
        $workEnd = Carbon::parse($validated['date'] . ' ' . $workingHour->end_time);
        $duration = $service->duration;

        $slots = [];
        $cursor = $workStart->copy();

        while ($cursor->copy()->addMinutes($duration)->lte($workEnd)) {
            $slotStart = $cursor->copy();
            $slotEnd = $cursor->copy()->addMinutes($duration);

            $overlaps = $blocked->contains(function ($appt) use ($validated, $slotStart, $slotEnd) {
                $bStart = Carbon::parse($validated['date'] . ' ' . $appt->start_time);
                $bEnd = Carbon::parse($validated['date'] . ' ' . $appt->end_time);
                return $slotStart->lt($bEnd) && $slotEnd->gt($bStart);
            });

            if (!$overlaps) {
                $slots[] = [
                    'start_time' => $slotStart->format('H:i'),
                    'end_time' => $slotEnd->format('H:i'),
                ];
            }

            $cursor->addMinutes($duration);
        }

        return response()->json([
            'data' => [
                'date' => $validated['date'],
                'service_id' => $service->service_id,
                'stylist_id' => $stylist->stylist_id,
                'duration' => $duration,
                'slots' => $slots,
            ],
            'message' => 'OK',
        ]);
    }
}
