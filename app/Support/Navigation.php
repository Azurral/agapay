<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The side menu (panel, Dec 4): one list in the order of the process, the same for every role, under group headings
 * (config agapay.nav). Each item is filtered by its permission, so a role only sees the pages it may open.
 */
final class Navigation
{
    /** @return list<array{label: ?string, items: list<array{label: string, url: string, icon: string, active: bool}>}> */
    public static function groups(User $user): array
    {
        return collect(config('agapay.nav', []))
            ->map(fn (array $group) => ['label' => $group['label'], 'items' => self::visible($user, $group['items'])])
            ->filter(fn (array $group) => $group['items'] !== [])
            ->values()
            ->all();
    }

    /** @return list<array{label: string, url: string, icon: string, active: bool}> every item, in menu order */
    public static function items(User $user): array
    {
        return array_merge(...array_column(self::groups($user), 'items') ?: [[]]);
    }

    private static function visible(User $user, array $items): array
    {
        return collect($items)
            ->filter(fn (array $item) => $user->hasPermission($item['permission']))
            // Items for one edition only (e.g. Backups on the cloud copy).
            ->filter(fn (array $item) => ! isset($item['edition']) || $item['edition'] === config('agapay.edition'))
            ->map(fn (array $item) => [
                'label' => $item['label'],
                'url' => Route::has($item['route']) ? route($item['route'], $item['query'] ?? []) : '#',
                'icon' => $item['icon'],
                'active' => self::isOpen($item),
            ])
            ->values()
            ->all();
    }

    /** The page being shown: same route (or one under it) and, where the item says so, the same query values. */
    private static function isOpen(array $item): bool
    {
        return Route::has($item['route']) && request()->routeIs($item['route'], $item['route'].'.*')
            && collect($item['match'] ?? [])->every(fn ($value, string $key) => request()->query($key) === $value);
    }
}
