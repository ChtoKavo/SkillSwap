<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;

class NotificationService
{
    public static function notifyUser(
        int $userId,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): Notification {
        return Notification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
            'read' => false,
        ]);
    }

    public static function notifyUsers(
        iterable $userIds,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): void {
        collect($userIds)
            ->filter()
            ->unique()
            ->each(fn ($userId) => self::notifyUser((int) $userId, $type, $title, $message, $data));
    }

    public static function notifyRoles(
        array $roles,
        string $type,
        string $title,
        string $message,
        array $data = [],
        array $excludeUserIds = []
    ): void {
        $userIds = User::whereHas('roles', fn ($query) => $query->whereIn('name', $roles))
            ->whereNotIn('id', $excludeUserIds)
            ->pluck('id');

        self::notifyUsers($userIds, $type, $title, $message, $data);
    }
}
