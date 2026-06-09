<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Services\NotificationService;
use App\Services\UserInteractionService;
use Illuminate\Http\Request;

class ComplaintController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'accused_id' => ['required', 'exists:users,id'],
            'type' => ['required', 'string', 'in:inappropriate_behavior,fraud,harassment,spam,other'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        if ((int) $validated['accused_id'] === (int) $request->user()->id) {
            return response()->json([
                'message' => 'Вы не можете пожаловаться на самого себя',
            ], 422);
        }

        if (!UserInteractionService::hasApprovedInteraction((int) $request->user()->id, (int) $validated['accused_id'])) {
            return response()->json([
                'message' => 'Пожаловаться можно только после одобренной заявки или заказа',
            ], 403);
        }

        $existingComplaint = Complaint::where('complainant_id', $request->user()->id)
            ->where('accused_id', $validated['accused_id'])
            ->whereIn('status', ['pending', 'reviewing'])
            ->first();

        if ($existingComplaint) {
            return response()->json([
                'message' => 'У вас уже есть активная жалоба на этого пользователя',
            ], 422);
        }

        $complaint = Complaint::create([
            'complainant_id' => $request->user()->id,
            'accused_id' => $validated['accused_id'],
            'type' => $validated['type'],
            'description' => $validated['description'],
            'status' => 'pending',
        ]);

        NotificationService::notifyRoles(
            ['admin', 'moderator'],
            'complaint_new',
            'Новая жалоба',
            "Поступила жалоба от {$request->user()->name}",
            ['complaint_id' => $complaint->id, 'accused_id' => $validated['accused_id']],
            [$request->user()->id]
        );

        return response()->json([
            'message' => 'Жалоба отправлена на рассмотрение',
            'complaint' => $complaint,
        ], 201);
    }
}
