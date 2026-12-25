<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Requests\OrderIndexRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\Request;
use App\Http\Requests\StoreOrderRequest;

class OrderController extends Controller
{
    use ApiResponse;

    // Get accessible orders
    public function index(OrderIndexRequest $request)
    {
        $this->authorize('viewAny', Order::class);

        $user = $request->user();

        $perPage = $request->validated()['per_page'] ?? 10;

        $query = Order::query();

        // Customers can see only their own orders
        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        }

        $orders = $query->latest()->paginate($perPage);

        return $this->successResponse(
            OrderResource::collection($orders),
            'Orders fetched successfully'
        );
    }

    public function store(StoreOrderRequest $request)
    {
        $user = $request->user();

        $order = Order::create([
            'user_id' => $user->id,
            'total_amount' => $request->validated()['total_amount'],
            'status' => 'pending',
        ]);

        return $this->successResponse(
            new OrderResource($order),
            'Order created successfully',
            201
        );
    }

    // Get a particular order
    public function show(Order $order)
    {
        $this->authorize('view', $order);

        return $this->successResponse(
            new OrderResource($order),
            'Order fetched successfully'
        );
    }

}
