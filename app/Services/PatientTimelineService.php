<?php

namespace App\Services;

use App\Enums\TimelineEventTypeEnum;
use App\Models\Complaint;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\Survey;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class PatientTimelineService
{
    /**
     * How many entries the timeline shows, and how many records of each type are
     * read before the merge.
     *
     * The two numbers are the same on purpose. Reading the newest N of each type
     * before merging makes the newest N of the merged list exact: no entry can
     * belong to the true top N while ranking below the Nth of its own type, so the
     * read limit can never drop an entry that should have been shown. This is also
     * why the list needs no pagination: each request costs four bounded queries
     * whatever the patient's history is.
     *
     * It is public so the bound is stated once — the screen's footer and its test
     * both read it from here instead of repeating the number.
     */
    public const ENTRY_LIMIT = 10;

    /**
     * Everything that happened to one patient, in one chronological list.
     *
     * The counts are all-time, so a history longer than the display limit still
     * reports its true size instead of the size of the list on screen.
     *
     * @return array{
     *     timeline: list<array{
     *         type: TimelineEventTypeEnum,
     *         occurred_at: CarbonImmutable,
     *         title: string,
     *         description: string|null,
     *         status_label: string|null,
     *         status_classes: string|null,
     *         model: Model,
     *     }>,
     *     timelineCounts: array<string, int>,
     * }
     */
    public function forPatient(Patient $patient): array
    {
        $entries = [
            ...$this->visitEntries($patient),
            ...$this->followUpEntries($patient),
            ...$this->surveyEntries($patient),
            ...$this->complaintEntries($patient),
        ];

        /*
         * Newest first. The sort is stable, so two records written at the same
         * instant keep the order their types were gathered in and the list always
         * renders the same way for the same history.
         */
        usort($entries, fn (array $a, array $b): int => $b['occurred_at'] <=> $a['occurred_at']);

        return [
            'timeline' => array_slice($entries, 0, self::ENTRY_LIMIT),
            'timelineCounts' => [
                TimelineEventTypeEnum::VISIT->value => $patient->visits()->count(),
                TimelineEventTypeEnum::FOLLOW_UP->value => FollowUp::query()
                    ->where('patient_id', $patient->getKey())
                    ->count(),
                TimelineEventTypeEnum::SURVEY->value => Survey::query()
                    ->where('patient_id', $patient->getKey())
                    ->count(),
                TimelineEventTypeEnum::COMPLAINT->value => Complaint::query()
                    ->where('patient_id', $patient->getKey())
                    ->count(),
            ],
        ];
    }

    /**
     * A visit is dated by its clinical date, the same column the register sorts by.
     *
     * @return list<array{
     *     type: TimelineEventTypeEnum,
     *     occurred_at: CarbonImmutable,
     *     title: string,
     *     description: string|null,
     *     status_label: string|null,
     *     status_classes: string|null,
     *     model: Model,
     * }>
     */
    private function visitEntries(Patient $patient): array
    {
        return $patient->visits()
            ->with('doctor:id,fullname')
            ->orderByDesc('date')
            ->limit(self::ENTRY_LIMIT)
            ->get()
            ->map(fn (Visit $visit): array => [
                'type' => TimelineEventTypeEnum::VISIT,
                'occurred_at' => CarbonImmutable::instance($visit->date),
                'title' => $visit->doctor === null
                    ? 'زيارة سريرية'
                    : 'زيارة سريرية · د. '.$visit->doctor->fullname,
                'description' => $visit->reason,
                'status_label' => $visit->status_label,
                'status_classes' => $visit->status_badge_classes,
                'model' => $visit,
            ])
            ->all();
    }

    /**
     * A follow-up is dated by its due date: a missed follow-up has no completion
     * moment, so the due date is the only moment every status shares.
     *
     * @return list<array{
     *     type: TimelineEventTypeEnum,
     *     occurred_at: CarbonImmutable,
     *     title: string,
     *     description: string|null,
     *     status_label: string|null,
     *     status_classes: string|null,
     *     model: Model,
     * }>
     */
    private function followUpEntries(Patient $patient): array
    {
        return FollowUp::query()
            ->where('patient_id', $patient->getKey())
            ->orderByDesc('due_date')
            ->limit(self::ENTRY_LIMIT)
            ->get()
            ->map(fn (FollowUp $followUp): array => [
                'type' => TimelineEventTypeEnum::FOLLOW_UP,
                'occurred_at' => CarbonImmutable::instance($followUp->due_date),
                'title' => 'متابعة مجدولة',
                'description' => $followUp->outcome_note ?: $followUp->reason,
                'status_label' => $followUp->status_label,
                'status_classes' => $followUp->status_badge_classes,
                'model' => $followUp,
            ])
            ->all();
    }

    /**
     * @return list<array{
     *     type: TimelineEventTypeEnum,
     *     occurred_at: CarbonImmutable,
     *     title: string,
     *     description: string|null,
     *     status_label: string|null,
     *     status_classes: string|null,
     *     model: Model,
     * }>
     */
    private function surveyEntries(Patient $patient): array
    {
        return Survey::query()
            ->where('patient_id', $patient->getKey())
            ->orderByDesc('created_at')
            ->limit(self::ENTRY_LIMIT)
            ->get()
            ->map(fn (Survey $survey): array => [
                'type' => TimelineEventTypeEnum::SURVEY,
                'occurred_at' => CarbonImmutable::instance($survey->created_at),
                'title' => 'استبيان رضا · '.$survey->rating.' ★',
                'description' => $survey->comment,
                'status_label' => $survey->rating_label,
                'status_classes' => $survey->rating_badge_classes,
                'model' => $survey,
            ])
            ->all();
    }

    /**
     * @return list<array{
     *     type: TimelineEventTypeEnum,
     *     occurred_at: CarbonImmutable,
     *     title: string,
     *     description: string|null,
     *     status_label: string|null,
     *     status_classes: string|null,
     *     model: Model,
     * }>
     */
    private function complaintEntries(Patient $patient): array
    {
        return Complaint::query()
            ->where('patient_id', $patient->getKey())
            ->orderByDesc('created_at')
            ->limit(self::ENTRY_LIMIT)
            ->get()
            ->map(fn (Complaint $complaint): array => [
                'type' => TimelineEventTypeEnum::COMPLAINT,
                'occurred_at' => CarbonImmutable::instance($complaint->created_at),
                'title' => $complaint->title,
                'description' => $complaint->description,
                'status_label' => $complaint->status_label,
                'status_classes' => $complaint->status_badge_classes,
                'model' => $complaint,
            ])
            ->all();
    }
}
