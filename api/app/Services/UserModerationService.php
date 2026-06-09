<?php

namespace App\Services;

use App\Models\User;
use App\Models\Warning;

class UserModerationService
{
    public const WARNING_BAN_THRESHOLD = 5;

    public static function issueWarning(
        User $accused,
        User $issuer,
        ?int $complaintId,
        string $reason,
        string $notes
    ): array {
        $warning = Warning::create([
            'user_id' => $accused->id,
            'moderator_id' => $issuer->id,
            'complaint_id' => $complaintId,
            'reason' => $reason,
            'notes' => $notes,
        ]);

        $userBanned = static::autoBanIfNeeded($accused);

        return [
            'warning' => $warning,
            'user_banned' => $userBanned,
            'warnings_count' => $accused->warnings()->count(),
        ];
    }

    public static function autoBanIfNeeded(User $user): bool
    {
        $warningsCount = $user->warnings()->count();

        if ($warningsCount < self::WARNING_BAN_THRESHOLD || $user->is_banned) {
            return false;
        }

        $user->update([
            'is_banned' => true,
            'banned_reason' => 'Автоматическая блокировка после 5 предупреждений',
        ]);

        $user->tokens()->delete();

        return true;
    }
}
