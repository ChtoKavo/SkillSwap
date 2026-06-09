<?php

namespace App\Services;

use App\Models\MentorRequest;
use App\Models\OrderApplication;

class UserInteractionService
{
    public static function hasApprovedInteraction(int $firstUserId, int $secondUserId): bool
    {
        if ($firstUserId === $secondUserId) {
            return false;
        }

        $hasMentorInteraction = MentorRequest::whereIn('status', ['in_progress', 'completed'])
            ->where(function ($query) use ($firstUserId, $secondUserId) {
                $query->where(function ($nested) use ($firstUserId, $secondUserId) {
                    $nested->where('student_id', $firstUserId)
                        ->where('mentor_id', $secondUserId);
                })->orWhere(function ($nested) use ($firstUserId, $secondUserId) {
                    $nested->where('student_id', $secondUserId)
                        ->where('mentor_id', $firstUserId);
                });
            })
            ->exists();

        if ($hasMentorInteraction) {
            return true;
        }

        return OrderApplication::where('status', 'approved')
            ->whereHas('order', function ($query) use ($firstUserId, $secondUserId) {
                $query->where(function ($nested) use ($firstUserId, $secondUserId) {
                    $nested->where('client_id', $firstUserId)
                        ->where('freelancer_id', $secondUserId);
                })->orWhere(function ($nested) use ($firstUserId, $secondUserId) {
                    $nested->where('client_id', $secondUserId)
                        ->where('freelancer_id', $firstUserId);
                });
            })
            ->exists();
    }
}
