<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function daily(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date_format:Y-m-d',
        ]);

        $date = $validated['date'];

        $appointments = Appointment::whereDate('appointment_date', $date)->get();
        $byStatus = $appointments->groupBy('status')->map->count();

        $totalRevenue = Payment::where('payment_status', 'paid')
            ->whereHas('appointment', fn ($q) => $q->whereDate('appointment_date', $date))
            ->sum('amount');

        $byService = DB::table('appointments')
            ->join('services', 'appointments.service_id', '=', 'services.service_id')
            ->leftJoin('payments', function ($join) {
                $join->on('appointments.appointment_id', '=', 'payments.appointment_id')
                     ->where('payments.payment_status', '=', 'paid');
            })
            ->whereDate('appointments.appointment_date', $date)
            ->groupBy('services.service_id', 'services.service_name')
            ->select(
                'services.service_id',
                'services.service_name',
                DB::raw('COUNT(appointments.appointment_id) as count'),
                DB::raw('COALESCE(SUM(payments.amount), 0) as revenue')
            )
            ->get();

        return response()->json([
            'data' => [
                'date' => $date,
                'total_appointments' => $appointments->count(),
                'by_status' => $byStatus,
                'total_revenue' => number_format((float) $totalRevenue, 2, '.', ''),
                'by_service' => $byService,
            ],
            'message' => 'OK',
        ]);
    }

    public function revenue(Request $request)
    {
        $validated = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'stylist_id' => 'nullable|integer|exists:stylists,stylist_id',
            'service_id' => 'nullable|integer|exists:services,service_id',
        ]);

        $query = DB::table('payments')
            ->join('appointments', 'payments.appointment_id', '=', 'appointments.appointment_id')
            ->where('payments.payment_status', 'paid')
            ->whereDate('appointments.appointment_date', '>=', $validated['from'])
            ->whereDate('appointments.appointment_date', '<=', $validated['to']);

        if (!empty($validated['stylist_id'])) {
            $query->where('appointments.stylist_id', $validated['stylist_id']);
        }
        if (!empty($validated['service_id'])) {
            $query->where('appointments.service_id', $validated['service_id']);
        }

        $daily = (clone $query)
            ->groupBy('appointments.appointment_date')
            ->orderBy('appointments.appointment_date')
            ->select(
                'appointments.appointment_date as date',
                DB::raw('SUM(payments.amount) as revenue'),
                DB::raw('COUNT(payments.payment_id) as paid_count')
            )
            ->get();

        $totalRevenue = $daily->sum('revenue');

        return response()->json([
            'data' => [
                'from' => $validated['from'],
                'to' => $validated['to'],
                'total_revenue' => number_format((float) $totalRevenue, 2, '.', ''),
                'daily' => $daily,
            ],
            'message' => 'OK',
        ]);
    }
}
