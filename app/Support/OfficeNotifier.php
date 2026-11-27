<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\WorkflowNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Tells an office it is their turn (panel, Dec 4): every active account of that office that may take the next step
 * gets a notification under the bell. A barangay office means that barangay's secretaries only.
 */
final class OfficeNotifier
{
    /** @return Collection<int, User> active accounts of the office holding the permission */
    public static function recipients(string $office, string $permission, ?int $barangayId = null): Collection
    {
        return User::with('role.permissions')->where('status', User::STATUS_ACTIVE)->whereNotNull('role_id')->get()
            ->filter(fn (User $user) => $user->office() === $office && $user->hasPermission($permission)
                && ($barangayId === null || (int) $user->barangay_id === $barangayId))
            ->values();
    }

    public static function notify(string $office, string $permission, string $title, string $body, string $url, ?User $except = null, ?int $barangayId = null): void
    {
        $users = self::recipients($office, $permission, $barangayId)->reject(fn (User $user) => $except && $user->is($except));
        if ($users->isNotEmpty()) {
            Notification::send($users, new WorkflowNotification($title, $body, $url));
        }
    }
}
