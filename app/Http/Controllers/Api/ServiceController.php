<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index(Request $request)
    {
        $query = Service::query();

        $user = $request->user('sanctum'); // null បើជាអ្នកមើលមិនទាន់ login

        if ($user && $user->role === 'admin' && $request->has('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        } else {
            $query->where('is_active', true);
        }

        if ($request->filled('search')) {
            $query->where('service_name', 'ilike', '%' . $request->search . '%');
        }

        $perPage = (int) $request->input('per_page', 15);
        $paginated = $query->orderBy('service_id')->paginate($perPage);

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
        $service = Service::find($id);

        $user = $request->user('sanctum');
        $isAdmin = $user && $user->role === 'admin';

        if (! $service || (! $service->is_active && ! $isAdmin)) {
            return response()->json(['message' => 'Service not found.'], 404);
        }

        return response()->json(['data' => $service, 'message' => 'OK']);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'service_name' => 'required|string|max:100|unique:services,service_name',
            'description' => 'nullable|string',
            'duration' => 'required|integer|min:5|max:480',
            'price' => 'required|numeric|min:0',
            'is_active' => 'boolean',
        ]);

        $service = Service::create($validated);

        return response()->json([
            'data' => $service,
            'message' => 'Service created',
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $service = Service::find($id);
        if (!$service) {
            return response()->json(['message' => 'Service not found.'], 404);
        }

        $validated = $request->validate([
            'service_name' => 'required|string|max:100|unique:services,service_name,' . $service->service_id . ',service_id',
            'description' => 'nullable|string',
            'duration' => 'required|integer|min:5|max:480',
            'price' => 'required|numeric|min:0',
            'is_active' => 'boolean',
        ]);

        $service->update($validated);

        return response()->json([
            'data' => $service,
            'message' => 'Service updated',
        ]);
    }

    public function destroy($id)
    {
        $service = Service::find($id);
        if (!$service) {
            return response()->json(['message' => 'Service not found.'], 404);
        }

        $service->update(['is_active' => false]);

        return response()->json([
            'data' => [
                'service_id' => $service->service_id,
                'is_active' => false,
            ],
            'message' => 'Service deactivated',
        ]);
    }
}
