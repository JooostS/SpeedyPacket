<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Wie veranderde wanneer welk veld van een pakket of gebruiker, met de oude en de nieuwe waarde.
 */
#[Fillable(['user_id', 'subject_type', 'subject_id', 'field', 'old_value', 'new_value'])]
class ChangeLog extends Model
{
    /**
     * Logt van elk gewijzigd veld de oude en nieuwe waarde (BR-08). Aanroepen vóór save().
     *
     * @param  string  $subjectType  'package' of 'user'
     * @param  list<string>  $except  velden die nooit in het log komen, zoals een wachtwoord
     */
    public static function recordDirty(string $subjectType, Model $subject, User $actor, array $except = []): void
    {
        foreach (array_diff_key($subject->getDirty(), array_flip([...$except, 'updated_at'])) as $field => $newValue) {
            static::record($subjectType, $subject, $actor, $field, $subject->getOriginal($field), $newValue);
        }
    }

    /**
     * Logt één wijziging, ook als het geen kolom is (bijvoorbeeld "2FA gereset").
     */
    public static function record(string $subjectType, Model $subject, User $actor, string $field, mixed $old, mixed $new): void
    {
        static::create([
            'user_id' => $actor->id,
            'subject_type' => $subjectType,
            'subject_id' => $subject->getKey(),
            'field' => $field,
            'old_value' => $old,
            'new_value' => $new,
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
