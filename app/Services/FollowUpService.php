<?php

namespace App\Services;

use App\Models\FollowUp;
use App\Queries\FollowUpQuery;
use Illuminate\Support\Facades\DB;

class FollowUpService
{
    /*
     * A scheduled follow-up is completed from its outcome note or cancelled; it
     * never becomes `missed` by hand. Only the scheduled `followups:update-overdue`
     * command marks a follow-up missed, and from `missed` it can still be
     * rescheduled or cancelled.
     */
    private const TRANSITIONS = [
        'scheduled' => ['done', 'cancelled'],
        'missed' => ['scheduled', 'cancelled'],
        'cancelled' => ['scheduled'],
        'done' => [],
    ];

    public function canTransitionTo(string $status, string $currentStatus): bool
    {
        if ($status === $currentStatus) {
            return true;
        }

        return in_array($status, self::TRANSITIONS[$currentStatus] ?? [], true);
    }

    public function __construct(
        private FollowUpQuery $followUpQuery,
        private AuditLogger $auditLogger,
    ) {}

    public function paginateIndex(array $filters): array
    {
        $query = FollowUp::with(['patient', 'visit.doctor.clinic', 'creator'])
            ->latest('due_date');

        $query = $this->followUpQuery->getIndexQuery($query, $filters);

        return [
            'followups' => $query->paginate(15)->withQueryString(),
            'stats' => $this->followUpQuery->getStatistics(),
        ];
    }

    public function update(FollowUp $followup, array $data, ?int $actorId): bool
    {
        unset($data['patient_id'], $data['visit_id']);

        return DB::transaction(function () use ($followup, $data, $actorId): bool {
            $lockedFollowUp = FollowUp::query()
                ->whereKey($followup->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canTransitionTo((string) $data['status'], (string) $lockedFollowUp->status)) {
                return false;
            }

            $data['completed_at'] = $data['status'] === 'done'
                ? ($lockedFollowUp->completed_at ?? now())
                : null;
            $data['updated_by'] = $actorId;

            $original = $lockedFollowUp->getOriginal();
            $lockedFollowUp->update($data);

            $this->auditLogger->recordChange('follow_up.updated', $lockedFollowUp, $original, $actorId);

            return true;
        });
    }

    /**
     * Mark a scheduled follow-up as done, with the outcome that was reached.
     *
     * The status is checked under the row lock, so two concurrent completions
     * cannot both pass and overwrite the outcome and completion moment.
     *
     * @return bool whether the follow-up was completed
     */
    public function complete(FollowUp $followup, ?string $outcomeNote, ?int $actorId): bool
    {
        return DB::transaction(function () use ($followup, $outcomeNote, $actorId): bool {
            $lockedFollowUp = FollowUp::query()
                ->whereKey($followup->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedFollowUp->status !== 'scheduled') {
                return false;
            }

            $original = $lockedFollowUp->getOriginal();

            $lockedFollowUp->update([
                'outcome_note' => $outcomeNote,
                'status' => 'done',
                'completed_at' => now(),
                'updated_by' => $actorId,
            ]);

            $this->auditLogger->recordChange('follow_up.completed', $lockedFollowUp, $original, $actorId);

            return true;
        });
    }

    /**
     * Move a follow-up to another status.
     *
     * The current status is read after the row is locked, so two concurrent
     * status changes cannot both pass the transition check. The completion
     * moment is written with the status, exactly as update() and complete() do.
     *
     * @return array{outcome: string, current_label: string}
     */
    public function changeStatus(FollowUp $followup, string $status, ?int $actorId): array
    {
        return DB::transaction(function () use ($followup, $status, $actorId): array {
            $lockedFollowUp = FollowUp::query()
                ->whereKey($followup->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $currentLabel = $lockedFollowUp->status_label;

            if ($lockedFollowUp->status === 'done') {
                return ['outcome' => 'done', 'current_label' => $currentLabel];
            }

            if (! $this->canTransitionTo($status, (string) $lockedFollowUp->status)) {
                return ['outcome' => 'invalid', 'current_label' => $currentLabel];
            }

            $original = $lockedFollowUp->getOriginal();

            $lockedFollowUp->update([
                'status' => $status,
                'completed_at' => $status === 'done' ? ($lockedFollowUp->completed_at ?? now()) : null,
                'updated_by' => $actorId,
            ]);

            $this->auditLogger->recordChange(
                $status === 'cancelled' ? 'follow_up.cancelled' : 'follow_up.rescheduled',
                $lockedFollowUp,
                $original,
                $actorId,
            );

            return ['outcome' => 'updated', 'current_label' => $currentLabel];
        });
    }

    public function delete(FollowUp $followup, ?int $actorId = null): void
    {
        $this->auditLogger->recordDeletion('follow_up.deleted', $followup, $actorId);

        $followup->delete();
    }
}
