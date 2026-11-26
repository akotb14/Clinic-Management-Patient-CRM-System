<?php

namespace App\Services;

use App\Models\AuditEvent;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The only writer of the audit trail.
 *
 * Every method takes the acting user explicitly rather than reading the session,
 * because the services already resolve the actor at the request boundary and a
 * log entry has to name the same user the change is attributed to.
 *
 * The write is a plain insert, so a service that calls this inside its
 * transaction records the event only if that transaction commits: a change that
 * was rolled back leaves no audit row behind, and an audit row never describes
 * something that did not happen.
 */
class AuditLogger
{
    /**
     * Attributes that are never written to the log, whatever model carries them.
     */
    private const REDACTED = ['password', 'remember_token'];

    /**
     * Attributes whose movement is not worth a log row of its own.
     *
     * The timestamps are machinery and `updated_by` repeats the `actor_id` on the
     * row itself. Excluding them keeps a row about the change a person made, and
     * makes a save that changed nothing record nothing.
     */
    private const IGNORED_IN_DIFF = ['created_at', 'updated_at', 'updated_by'];

    public function recordCreation(string $event, Model $subject, ?int $actorId): void
    {
        $this->write($event, $subject, $actorId, null, $this->attributes($subject));
    }

    /**
     * Record the attributes that changed, given the subject's state before the write.
     *
     * @param  array<string, mixed>  $original  `$model->getOriginal()` taken before saving
     */
    public function recordChange(string $event, Model $subject, array $original, ?int $actorId): void
    {
        $before = [];
        $after = [];

        foreach ($subject->getAttributes() as $attribute => $value) {
            if (in_array($attribute, self::IGNORED_IN_DIFF, true)) {
                continue;
            }

            if (in_array($attribute, self::REDACTED, true)) {
                continue;
            }

            /*
             * A column the model did not carry when the snapshot was taken reads as
             * null. `getOriginal()` on a freshly created model holds only the
             * columns that were written, so treating a missing key as "cannot have
             * changed" would make the first change to a defaulted column — the
             * phone number added to a patient, the deleted_at of an archive —
             * invisible in the very log that exists to show it.
             */
            $previous = $this->normalize($original[$attribute] ?? null);
            $current = $this->normalize($value);

            if ($previous === $current) {
                continue;
            }

            $before[$attribute] = $previous;
            $after[$attribute] = $current;
        }

        if ($after === []) {
            return;
        }

        $this->write($event, $subject, $actorId, $before, $after);
    }

    /**
     * Reduce a raw attribute to something that compares and stores predictably.
     *
     * The raw attribute of a date column is a `Carbon` on an instance that was
     * just written and a string on one that was read back, and the two are not
     * `===`. Normalising here is what stops a row claiming a date changed when it
     * did not.
     */
    private function normalize(mixed $value): mixed
    {
        return $value instanceof DateTimeInterface
            ? $value->format('Y-m-d H:i:s')
            : $value;
    }

    public function recordDeletion(string $event, Model $subject, ?int $actorId): void
    {
        $this->write($event, $subject, $actorId, $this->attributes($subject), null);
    }

    /**
     * Record that a record was opened.
     *
     * Reads carry no diff. What matters is that the patient file was looked at,
     * by whom and when — the question a clinical access review asks.
     */
    public function recordView(string $event, Model $subject, ?int $actorId): void
    {
        $this->write($event, $subject, $actorId, null, null);
    }

    /**
     * The model's raw attributes with the secrets removed.
     *
     * Raw rather than cast, so a row says what was stored rather than how the
     * application happened to render it at the time.
     *
     * @return array<string, mixed>
     */
    private function attributes(Model $subject): array
    {
        return array_diff_key($subject->getAttributes(), array_flip(self::REDACTED));
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function write(string $event, Model $subject, ?int $actorId, ?array $before, ?array $after): AuditEvent
    {
        $request = request();
        $requestId = $request->attributes->get('request_id');

        return AuditEvent::create([
            'event' => $event,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'actor_id' => $actorId,
            'before' => $before,
            'after' => $after,
            'request_id' => $requestId,
            'ip_address' => $requestId === null ? null : $request->ip(),
            'user_agent' => $requestId === null ? null : Str::limit((string) $request->userAgent(), 255, ''),
            'created_at' => now(),
        ]);
    }
}
