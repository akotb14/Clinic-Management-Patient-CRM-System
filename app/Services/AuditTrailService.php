<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * Reads the audit trail back.
 *
 * Kept apart from {@see AuditLogger}, which only writes: the screen that inspects
 * the log must not be able to reach a method that adds to it.
 */
class AuditTrailService
{
    private const PAGE_SIZE = 30;

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     events: LengthAwarePaginator,
     *     eventNames: list<string>,
     *     subjectLabels: array<class-string, string>,
     *     actors: Collection<int, User>,
     * }
     */
    public function paginateIndex(array $filters): array
    {
        $query = AuditEvent::query()
            ->with('actor')
            ->latest('created_at')
            ->latest('id');

        $query
            ->when(
                $filters['event'] ?? null,
                fn ($query, string $event) => $query->where('event', 'like', "%{$event}%"),
            )
            ->when(
                $filters['actor_id'] ?? null,
                fn ($query, int|string $actorId) => $query->where('actor_id', $actorId),
            )
            ->when(
                $filters['subject_type'] ?? null,
                fn ($query, string $subjectType) => $query->where('subject_type', $subjectType),
            )
            ->when(
                $filters['from'] ?? null,
                fn ($query, string $from) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()),
            )
            ->when(
                $filters['to'] ?? null,
                fn ($query, string $to) => $query->where('created_at', '<=', Carbon::parse($to)->endOfDay()),
            );

        return [
            'events' => $query->paginate(self::PAGE_SIZE)->withQueryString(),
            'eventNames' => $this->eventNames(),
            'subjectLabels' => AuditEvent::subjectLabels(),
            'actors' => $this->actors(),
        ];
    }

    /**
     * The event names the log actually contains.
     *
     * Read from the trail rather than kept in a list beside it, so the filter can
     * only offer an event that has happened and cannot fall behind a new one.
     *
     * @return list<string>
     */
    private function eventNames(): array
    {
        return AuditEvent::query()
            ->distinct()
            ->orderBy('event')
            ->pluck('event')
            ->all();
    }

    /**
     * The users who appear in the log, for the actor filter.
     *
     * @return Collection<int, User>
     */
    private function actors(): Collection
    {
        return User::query()
            ->whereIn('id', AuditEvent::query()->whereNotNull('actor_id')->distinct()->pluck('actor_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
