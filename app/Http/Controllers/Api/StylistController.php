<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Stylist;
use App\Models\User;
use App\Models\WorkingHour;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StylistController extends Controller
{
    public function index(Request $request)
    {
        $query = Stylist::where('is_active', true);

        if ($request->filled('service_id')) {
            $serviceId = $request->service_id;
            $query->whereHas('services', fn ($q) => $q->where('services.service_id', $serviceId));
        }

        $perPage = (int) $request->input('per_page', 15);
        $paginated = $query->orderBy('stylist_id')->paginate($perPage);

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
        $stylist = Stylist::with(['services', 'workingHours'])->find($id);
        if (!$stylist) {
            return response()->json(['message' => 'Stylist not found.'], 404);
        }

        return response()->json(['data' => $stylist, 'message' => 'OK']);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:100',
            'email' => 'required|email|max:100|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:8',
            'skills' => 'nullable|string',
            'bio' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $stylist = DB::transaction(function () use ($validated) {
            $user = User::create([
                'full_name' => $validated['full_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => $validated['password'],
                'role' => 'stylist',
                'is_active' => $validated['is_active'] ?? true,
            ]);

            return Stylist::create([
                'user_id' => $user->user_id,
                'full_name' => $validated['full_name'],
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'],
                'skills' => $validated['skills'] ?? null,
                'bio' => $validated['bio'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);
        });

        return response()->json([
            'data' => $stylist,
            'message' => 'Stylist created',
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $stylist = Stylist::find($id);
        if (!$stylist) {
            return response()->json(['message' => 'Stylist not found.'], 404);
        }

        $validated = $request->validate([
            'skills' => 'nullable|string',
            'bio' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $stylist->update($validated);

        if (array_key_exists('is_active', $validated)) {
            $stylist->user()->update(['is_active' => $validated['is_active']]);
        }

        return response()->json([
            'data' => $stylist,
            'message' => 'Stylist updated',
        ]);
    }

    public function destroy($id)
    {
        $stylist = Stylist::find($id);
        if (!$stylist) {
            return response()->json(['message' => 'Stylist not found.'], 404);
        }

        DB::transaction(function () use ($stylist) {
            $stylist->update(['is_active' => false]);
            $stylist->user()->update(['is_active' => false]);
        });

        return response()->json([
            'data' => ['stylist_id' => $stylist->stylist_id, 'is_active' => false],
            'message' => 'Stylist deactivated',
        ]);
    }

    public function updateServices(Request $request, $id)
    {
        $stylist = Stylist::find($id);
        if (!$stylist) {
            return response()->json(['message' => 'Stylist not found.'], 404);
        }

        $validated = $request->validate([
            'service_ids' => 'required|array',
            'service_ids.*' => 'integer|exists:services,service_id',
        ]);

        $stylist->services()->sync($validated['service_ids']);

        return response()->json([
            'data' => [
                'stylist_id' => $stylist->stylist_id,
                'service_ids' => $validated['service_ids'],
            ],
            'message' => 'Stylist services updated',
        ]);
    }

    public function workingHours($id)
    {
        $stylist = Stylist::find($id);
        if (!$stylist) {
            return response()->json(['message' => 'Stylist not found.'], 404);
        }

        return response()->json([
            'data' => $stylist->workingHours()->get(),
            'message' => 'OK',
        ]);
    }

    public function updateWorkingHours(Request $request, $id)
    {
        $stylist = Stylist::find($id);
        if (!$stylist) {
            return response()->json(['message' => 'Stylist not found.'], 404);
        }

        $validated = $request->validate([
            'hours' => 'required|array|min:1',
            'hours.*.day_of_week' => 'required|integer|min:0|max:6|distinct',
            'hours.*.start_time' => 'required|date_format:H:i',
            'hours.*.end_time' => 'required|date_format:H:i',
            'hours.*.is_day_off' => 'required|boolean',
        ]);

        foreach ($validated['hours'] as $idx => $row) {
            if (!$row['is_day_off'] && $row['end_time'] <= $row['start_time']) {
                return response()->json([
                    'message' => 'Validation error.',
                    'errors' => ["hours.{$idx}.end_time" => ['The end time must be after start time.']],
                ], 422);
            }
        }

        DB::transaction(function () use ($stylist, $validated) {
            WorkingHour::where('stylist_id', $stylist->stylist_id)->delete();
            foreach ($validated['hours'] as $row) {
                WorkingHour::create([
                    'stylist_id' => $stylist->stylist_id,
                    'day_of_week' => $row['day_of_week'],
                    'start_time' => $row['start_time'],
                    'end_time' => $row['end_time'],
                    'is_day_off' => $row['is_day_off'],
                ]);
            }
        });

        return response()->json([
            'data' => [
                'stylist_id' => $stylist->stylist_id,
                'hours' => $stylist->workingHours()->get(),
            ],
            'message' => 'Working hours updated',
        ]);
    }
}
