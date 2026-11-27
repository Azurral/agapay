<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * A barangay secretary sees and acts for their own barangay only (panel, Dec 4). While such an account is signed in,
 * every query of the model is limited to that barangay, so lists, search, profile links and actions on another
 * barangay's farmers find nothing (404). Other offices, the console and queued work see everything.
 *
 * The model says how it reaches the barangay in barangayScope(Builder, int).
 */
trait BarangayScoped
{
    public static function bootBarangayScoped(): void
    {
        static::addGlobalScope('barangay', function (Builder $query) {
            // Only an already-resolved user: resolving it here would query users inside this query.
            $barangay = Auth::hasUser() ? Auth::user()?->barangayScope() : null;
            if ($barangay !== null) {
                static::barangayScope($query, $barangay);
            }
        });
    }

    abstract protected static function barangayScope(Builder $query, int $barangayId): void;
}
