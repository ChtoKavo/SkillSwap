<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $limit = min(max((int) $request->query('limit', 30), 1), 100);

        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->limit($limit)
            ->get();

        return response()->json([
            'data' => $notifications,
            'unread_count' => $request->user()->notifications()->where('read', false)->count(),
        ]);
    }

    public function markAllRead(Request $request)
    {
        $request->user()
            ->notifications()
            ->where('read', false)
            ->update(['read' => true]);

        return response()->json(['message' => 'Уведомления прочитаны']);
    }

    public function markRead(Request $request, $id)
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->update(['read' => true]);

        return response()->json($notification->fresh());
    }

    public function clear(Request $request)
    {
        $request->user()->notifications()->delete();

        return response()->json(['message' => 'Уведомления очищены']);
    }
}
