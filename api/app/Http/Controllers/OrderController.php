<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    // Create a new order for the catalog.
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|min:3|max:255',
            'description' => 'required|string|min:20|max:5000',
            'direction' => 'nullable|string|max:255',
            'budget' => 'required|numeric|min:1|max:10000000',
            'deadline' => 'nullable|date|after:today',
        ]);

        $order = Order::create([
            'client_id' => $request->user()->id,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'direction' => $validated['direction'] ?? null,
            'budget' => $validated['budget'],
            'deadline' => $validated['deadline'] ?? null,
            'status' => 'pending',
        ]);

        NotificationService::notifyRoles(
            ['admin', 'moderator'],
            'order_new',
            'Новый заказ на модерации',
            "Создан новый заказ для модерации: {$order->title}",
            ['order_id' => $order->id],
            [$request->user()->id]
        );

        return response()->json($order->load('client'), 201);
    }

    // Get order by ID with applications
    public function show(Order $order)
    {
        return response()->json($order->load('applications', 'client', 'freelancer'));
    }

    public function complete(Request $request, Order $order)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:10000000',
        ]);

        $user = $request->user();

        if ($user->id !== $order->client_id) {
            return response()->json(['message' => 'Only the client can complete and pay for the order'], 403);
        }

        $amount = $validated['amount'];

        if ($user->balance < $amount) {
            return response()->json(['message' => 'Insufficient balance'], 400);
        }

        if (!$order->freelancer_id) {
            return response()->json(['message' => 'Order has no assigned freelancer'], 422);
        }

        $freelancer = $order->freelancer;

        DB::beginTransaction();
        try {
            $user->decrement('balance', $amount);
            $freelancer->increment('balance', $amount);

            $user->transactions()->create([
                'type' => 'payment',
                'amount' => $amount,
                'commission' => 0,
                'net_amount' => $amount,
                'status' => 'completed',
            ]);

            $freelancer->transactions()->create([
                'type' => 'income',
                'amount' => $amount,
                'commission' => 0,
                'net_amount' => $amount,
                'status' => 'completed',
            ]);

            $order->update(['status' => 'completed']);

            NotificationService::notifyUser(
                $freelancer->id,
                'order_completed',
                'Заказ завершён',
                "Заказ «{$order->title}» завершён, оплата зачислена",
                ['order_id' => $order->id]
            );

            DB::commit();
            return response()->json(['message' => 'Order completed and payment transferred']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Payment failed', 'error' => $e->getMessage()], 500);
        }
    }
}
