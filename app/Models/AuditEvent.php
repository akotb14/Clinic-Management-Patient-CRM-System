<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * One recorded change, or one recorded view, written once.
 *
 * The row answers three questions a clinical record has to be able to answer
 * years later: who acted, on what, and with what values before and after. The
 * payloads hold only the attributes that changed, so a row stays meaningful
 * after the table it describes has gained columns.
 */
class AuditEvent extends Model
{
    use HasFactory;

    /**
     * A log entry has a creation moment and nothing else.
     *
     * @var bool
     */
    public $timestamps = false;

    protected $fillable = [
        'event',
        'subject_type',
        'subject_id',
        'actor_id',
        'before',
        'after',
        'request_id',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Refuse the write itself rather than relying on no screen offering it.
     *
     * A future route, a console command or a careless `save()` would otherwise
     * be able to rewrite history, and an audit trail that can be rewritten is
     * worth nothing in the conversation it exists for.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Audit events are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Audit events are append-only and cannot be deleted.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The record types this log describes, keyed by the class stored on the row.
     *
     * One list, so the filter on the audit screen and the label on each row can
     * never disagree about which records the trail covers.
     *
     * @return array<class-string, string>
     */
    public static function subjectLabels(): array
    {
        return [
            Patient::class => 'ملف مريض',
            Visit::class => 'زيارة',
            FollowUp::class => 'متابعة',
            Survey::class => 'استبيان',
            Complaint::class => 'شكوى',
        ];
    }

    /**
     * The Arabic name of the record this event is about.
     */
    public function getSubjectLabelAttribute(): string
    {
        return self::subjectLabels()[$this->subject_type]
            ?? class_basename($this->subject_type);
    }

    /**
     * The screen that opens the record, when it still has one.
     */
    public function getSubjectUrlAttribute(): ?string
    {
        return match ($this->subject_type) {
            Patient::class => route('patients.show', $this->subject_id),
            Visit::class => route('visits.show', $this->subject_id),
            FollowUp::class => route('follow_ups.show', $this->subject_id),
            Survey::class => route('surveys.show', $this->subject_id),
            Complaint::class => route('complaints.show', $this->subject_id),
            default => null,
        };
    }

    /**
     * The attributes this event changed, as before/after pairs.
     *
     * @return list<array{attribute: string, before: mixed, after: mixed}>
     */
    public function changedAttributes(): array
    {
        $changes = [];

        foreach ($this->after ?? [] as $attribute => $after) {
            if (! is_string($attribute)) {
                continue;
            }

            $changes[] = [
                'attribute' => $attribute,
                'before' => $this->before[$attribute] ?? null,
                'after' => $after,
            ];
        }

        return $changes;
    }
}
