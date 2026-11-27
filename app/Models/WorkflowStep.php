<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One step a request or an acknowledgment receipt took: which office did what, who, when, and why (note). */
#[Fillable(['subject_type', 'subject_id', 'office', 'action', 'label', 'note', 'user_id'])]
class WorkflowStep extends Model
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

    /** Writes the step for the account that took it. */
    public static function record(Model $subject, User $user, string $action, string $label, ?string $note = null): self
    {
        return static::create([
            'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'office' => $user->office(),
            'action' => $action, 'label' => $label, 'note' => $note !== null ? mb_substr($note, 0, 500) : null, 'user_id' => $user->id,
        ]);
    }
}
