<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A message an office leaves on a request or an acknowledgment receipt (e.g. APCO: "RSBSA No. missing"). */
#[Fillable(['subject_type', 'subject_id', 'user_id', 'office', 'body'])]
class WorkflowMessage extends Model
{
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function officeName(): string
    {
        return Role::OFFICES[$this->office] ?? $this->office;
    }
}
