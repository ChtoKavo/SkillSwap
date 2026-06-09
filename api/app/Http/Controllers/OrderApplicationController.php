<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderApplication;
use App\Services\NotificationService;
use Illuminate\Http\Request;

class OrderApplicationController extends Controller
{
    // Create a new order application (freelancer applies to order)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'message' => 'nullable|string|max:1000',
        ]);

        $order = Order::findOrFail($validated['order_id']);

        if ($order->client_id === $request->user()->id) {
            return response()->json(['error' => 'You cannot apply to your own order'], 403);
        }

        if ($order->status !== 'open') {
            return response()->json(['error' => 'Order is not open for applications'], 409);
        }

        $existingApplication = OrderApplication::where('order_id', $order->id)
            ->where('user_id', $request->user()->id)
            ->first();

        if ($existingApplication) {
            return response()->json(['error' => 'Already applied to this order'], 409);
        }

        $application = OrderApplication::create([
            'order_id' => $order->id,
            'user_id' => $request->user()->id,
            'message' => $validated['message'] ?? null,
            'status' => 'pending',
        ]);

        if ($order->status === 'open') {
            $order->update(['status' => 'applied']);
        }

        NotificationService::notifyUser(
            $order->client_id,
            'order_application_new',
            'Новый отклик на заказ',
            "{$request->user()->name} откликнулся на заказ «{$order->title}»",
            ['order_id' => $order->id, 'application_id' => $application->id]
        );

        return response()->json($application, 201);
    }

    // Get all applications for an order (for order creator/client)
    public function getOrderApplications(Request $request, Order $order)
    {
        if ($order->client_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $applications = $order->applications()->with('user')->orderBy('created_at', 'desc')->get();

        return response()->json($applications);
    }

    // Approve an application (client selects freelancer)
    public function approve(Request $request, OrderApplication $application)
    {
        $order = $application->order;

        if ($order->client_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $application->update(['status' => 'approved']);
        $order->update([
            'status' => 'in_progress',
            'freelancer_id' => $application->user_id,
            'selected_application_id' => $application->id,
        ]);

        // Reject all other applications
        OrderApplication::where('order_id', $order->id)
            ->where('id', '!=', $application->id)
            ->update(['status' => 'rejected']);

        NotificationService::notifyUser(
            $application->user_id,
            'order_application_approved',
            'Отклик одобрен',
            "Ваш отклик на заказ «{$order->title}» одобрен",
            ['order_id' => $order->id, 'application_id' => $application->id]
        );

        return response()->json($application);
    }

    // Reject an application
    public function reject(Request $request, OrderApplication $application)
    {
        $order = $application->order;

        if ($order->client_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $application->update(['status' => 'rejected']);

        NotificationService::notifyUser(
            $application->user_id,
            'order_application_rejected',
            'Отклик отклонён',
            "Ваш отклик на заказ «{$order->title}» отклонён",
            ['order_id' => $order->id, 'application_id' => $application->id]
        );

        return response()->json($application);
    }

    // Get applications for current user
    public function myApplications(Request $request)
    {
        $status = $request->query('status');

        $applications = OrderApplication::where('user_id', $request->user()->id)
            ->when($status, function ($query, $status) {
                if (strpos($status, ',') !== false) {
                    $statuses = array_map('trim', explode(',', $status));
                    $query->whereIn('status', $statuses);
                } else {
                    $query->where('status', $status);
                }
            })
            ->with(['order.client'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($applications);
    }
}
