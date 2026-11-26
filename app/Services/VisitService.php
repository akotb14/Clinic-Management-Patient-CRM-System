<?php

namespace App\Services;

use App\Models\FollowUp;
use App\Models\Visit;
use App\Queries\VisitQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VisitService
{
    /**
     * The statuses a visit reaches when its clinical work is over.
     */
    private const CLOSED_STATUSES = ['completed', 'cancelled'];

    public function __construct(
        private VisitQuery $visitQuery,
        private DoctorService $doctorService,
        private AuditLogger $auditLogger,
    ) {}

    public function paginateIndex(array $filters): array
    {

        $doctorId = $filters['doctor_id'] ?? null;

        $query = Visit::query()
            ->with([
                'patient:id,fullname,mrn,deleted_at',
                'doctor:id,fullname,clinic_id',
                'doctor.clinic:id,name',
                'creator:id,name',
                'survey',
            ])->latest();

        $stats = $this->visitQuery->getStatistics();

        $query = $this->visitQuery->getIndexQuery($query, $filters);

        return [
            'visits' => $query->paginate(20)->withQueryString(),
            'doctors' => $this->doctorService->getDoctorOptions($doctorId === null ? null : (int) $doctorId),
            'stats' => $stats,
        ];
    }

    public function create(array $data, ?int $actorId): Visit
    {
        $visit = Visit::create([
            ...$data,
            'visit_status' => 'created',
            'created_by' => $actorId,
        ]);

        $this->auditLogger->recordCreation('visit.created', $visit, $actorId);

        return $visit;
    }

    public function update(Visit $visit, array $data, ?int $actorId): void
    {
        DB::transaction(function () use ($visit, $data, $actorId): void {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            if (in_array($visit->visit_status, self::CLOSED_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'visit' => 'لا يمكن تعديل زيارة مكتملة أو ملغاة.',
                ]);
            }

            $original = $visit->getOriginal();
            $data['updated_by'] = $actorId;
            $visit->update($data);

            $this->auditLogger->recordChange('visit.updated', $visit, $original, $actorId);
        });
    }

    public function changeStatus(Visit $visit, array $data, ?int $actorId): void
    {
        DB::transaction(function () use ($visit, $data, $actorId): void {
            $lockedVisit = Visit::query()
                ->whereKey($visit->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedVisit->visit_status !== 'created') {
                throw ValidationException::withMessages([
                    'visit' => 'لا يمكن تنفيذ الإجراء؛ الزيارة ليست في حالة مجدولة.',
                ]);
            }

            if ($data['action'] === 'cancel') {
                $original = $lockedVisit->getOriginal();

                $lockedVisit->update([
                    'visit_status' => 'cancelled',
                    'updated_by' => $actorId,
                ]);

                $this->auditLogger->recordChange('visit.cancelled', $lockedVisit, $original, $actorId);

                return;
            }

            if ($data['action'] === 'complete_with_followup') {
                if (FollowUp::query()->where('visit_id', $lockedVisit->id)->exists()) {
                    throw ValidationException::withMessages([
                        'followup' => 'توجد متابعة مسجلة لهذه الزيارة بالفعل.',
                    ]);
                }

                $followUp = FollowUp::create([
                    'visit_id' => $lockedVisit->id,
                    'patient_id' => $lockedVisit->patient_id,
                    'status' => 'scheduled',
                    'due_date' => $data['due_date'],
                    'reason' => $data['reason'],
                    'created_by' => $actorId,
                ]);

                $this->auditLogger->recordCreation('follow_up.created', $followUp, $actorId);
            }

            $original = $lockedVisit->getOriginal();

            $lockedVisit->update([
                'visit_status' => 'completed',
                'updated_by' => $actorId,
            ]);

            $this->auditLogger->recordChange('visit.completed', $lockedVisit, $original, $actorId);
        });
    }

    public function delete(Visit $visit, ?int $actorId = null): bool
    {
        return DB::transaction(function () use ($visit, $actorId): bool {
            $lockedVisit = Visit::query()
                ->whereKey($visit->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedVisit->visit_status === 'completed') {
                return false;
            }

            $this->auditLogger->recordDeletion('visit.deleted', $lockedVisit, $actorId);

            $lockedVisit->delete();

            return true;
        });
    }
}
