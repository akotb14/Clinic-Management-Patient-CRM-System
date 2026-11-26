<?php

namespace App\Services;

use App\Models\Patient;
use App\Queries\PatientQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PatientService
{
    // The number of patients a dropdown loads before the register grows past it.
    private const OPTION_LIMIT = 500;

    private const MRN_ATTEMPTS = 5;

    public function __construct(
        private PatientQuery $patientQuery,
        private AuditLogger $auditLogger,
    ) {}

    public function paginateIndex(array $filters): array
    {
        $query = Patient::query()->latest();
        $patients = $this->patientQuery
            ->getIndexQuery($query, $filters)
            ->where('status', 'active')
            ->paginate(20)
            ->withQueryString();

        return [
            'patients' => $patients,
        ];
    }

    public function paginateArchived(): LengthAwarePaginator
    {
        return Patient::onlyTrashed()
            ->with('deleter')
            ->latest('deleted_at')
            ->paginate(20);
    }

    public function register(array $data, ?int $actorId): Patient
    {
        $data['created_by'] = $actorId;
        $data['status'] = 'active';

        $attempts = 0;

        while (true) {
            $attempts++;

            do {
                $mrn = 'MRN-'.strtoupper(Str::random(12));
            } while (Patient::withTrashed()->where('mrn', $mrn)->exists());

            $data['mrn'] = $mrn;

            try {
                $patient = Patient::create($data);

                $this->auditLogger->recordCreation('patient.created', $patient, $actorId);

                return $patient;
            } catch (UniqueConstraintViolationException $exception) {
                if (! Patient::withTrashed()->where('mrn', $mrn)->exists()) {
                    throw $exception;
                }

                if ($attempts >= self::MRN_ATTEMPTS) {
                    throw ValidationException::withMessages([
                        'mrn' => 'تعذر توليد رقم ملف طبي فريد. يرجى إعادة المحاولة.',
                    ]);
                }
            }
        }
    }

    /**
     * Change the demographic record, keeping the attribution the controller used
     * to write itself so a change and its actor are recorded in the same place.
     */
    public function update(Patient $patient, array $data, ?int $actorId): void
    {
        $original = $patient->getOriginal();

        $patient->update([
            ...$data,
            'updated_by' => $actorId,
        ]);

        $this->auditLogger->recordChange('patient.updated', $patient, $original, $actorId);
    }

    public function archive(Patient $patient, ?int $actorId): void
    {
        DB::transaction(function () use ($patient, $actorId): void {
            $original = $patient->getOriginal();

            $patient->forceFill(['deleted_by' => $actorId])->save();
            $patient->delete();

            $this->auditLogger->recordChange('patient.archived', $patient, $original, $actorId);
        });
    }

    public function restore(Patient $patient, ?int $actorId = null): void
    {
        $original = $patient->getOriginal();

        $patient->forceFill(['deleted_by' => null]);
        $patient->restore();

        $this->auditLogger->recordChange('patient.restored', $patient, $original, $actorId);
    }

    /**
     * Record that the file was opened.
     *
     * An access log answers a different question from a change log — who read
     * this record — and it is the one a clinical access review asks.
     */
    public function recordAccess(Patient $patient, ?int $actorId): void
    {
        $this->auditLogger->recordView('patient.viewed', $patient, $actorId);
    }

    public function paginateVisitHistory(Patient $patient): array
    {
        $visitsQuery = $patient->visits();

        $countsByStatus = (clone $visitsQuery)
            ->toBase()
            ->selectRaw('visit_status, COUNT(*) as aggregate')
            ->groupBy('visit_status')
            ->pluck('aggregate', 'visit_status');

        $visits = $visitsQuery
            ->with([
                'patient:id,fullname,mrn,deleted_at',
                'doctor.clinic',
                'creator',
                'survey',
            ])
            ->latest()
            ->paginate(20);

        return [
            'visits' => $visits,
            'visitCounts' => [
                'created' => (int) ($countsByStatus['created'] ?? 0),
                'completed' => (int) ($countsByStatus['completed'] ?? 0),
                'cancelled' => (int) ($countsByStatus['cancelled'] ?? 0),
            ],
        ];
    }

    public function getPatientOptions(): Collection
    {
        return Patient::query()
            ->select(['id', 'fullname', 'mrn', 'phone'])
            ->latest()
            ->limit(self::OPTION_LIMIT)
            ->get();
    }

    public function getPatientOption(int $patientId): ?Patient
    {
        return Patient::query()
            ->select(['id', 'fullname', 'mrn', 'phone'])
            ->whereKey($patientId)
            ->first();
    }
}
