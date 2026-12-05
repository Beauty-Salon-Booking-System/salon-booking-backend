<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $query = Customer::query();

        if ($request->filled('search')) {
            $term = '%' . $request->search . '%';
            $query->where(function ($q) use ($term) {
                $q->where('full_name', 'ilike', $term)
                  ->orWhere('phone', 'ilike', $term);
            });
        }

        $perPage = (int) $request->input('per_page', 15);
        $paginated = $query->orderBy('customer_id')->paginate($perPage);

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
        $customer = Customer::with(['appointments.service', 'appointments.stylist'])->find($id);
        if (!$customer) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }

        $user = $request->user();
        if ($user->role === 'customer' && $customer->user_id !== $user->user_id) {
            return response()->json(['message' => 'Forbidden. You can only view your own profile.'], 403);
        }

        return response()->json(['data' => $customer, 'message' => 'OK']);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:100',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string|max:255',
        ]);

        $customer = Customer::create($validated);

        return response()->json([
            'data' => $customer,
            'message' => 'Customer created',
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $customer = Customer::find($id);
        if (!$customer) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }

        $user = $request->user();
        if ($user->role === 'customer' && $customer->user_id !== $user->user_id) {
            return response()->json(['message' => 'Forbidden. You can only update your own profile.'], 403);
        }

        $validated = $request->validate([
            'full_name' => 'required|string|max:100',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string|max:255',
        ]);

        $customer->update($validated);

        return response()->json([
            'data' => $customer,
            'message' => 'Customer updated',
        ]);
    }

    public function destroy($id)
    {
        $customer = Customer::find($id);
        if (!$customer) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }

        if ($customer->appointments()->exists()) {
            return response()->json([
                'message' => 'Cannot delete customer with existing appointments.',
            ], 409);
        }

        $customer->delete();

        return response()->json([
            'data' => null,
            'message' => 'Customer deleted',
        ]);
    }
}
