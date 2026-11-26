<?php

namespace App\Services;

use App\Enums\MetricUnitEnum;
use App\Metrics\Metric;
use App\Metrics\Period;
use App\Models\Clinic;
use App\Models\Complaint;
use App\Models\Doctor;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\Survey;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;

class DashboardService
{
    /*
    |--------------------------------------------------------------------------
    | Which column dates a record for reporting
    |--------------------------------------------------------------------------
    |
    | A visit is reported on its clinical date: that is the day the work happened,
    | and the same column the register sorts and filters by. A follow-up is
    | reported on its due date, which is the only column all four of its statuses
    | share — a follow-up that was missed never got a completion moment, so
    | `completed_at` could not describe the missed half of the workload. A survey
    | and a complaint are reported on the day they were recorded.
    |
    | These four choices are why a period cannot be a single `whereBetween`
    | applied to every table in the same way.
    |
    */

    private const VISIT_DATE = 'date';

    private const FOLLOW_UP_DATE = 'due_date';

    private const SURVEY_DATE = 'created_at';

    private const COMPLAINT_DATE = 'created_at';

    /**
     * Every figure the dashboard renders, keyed by the view variable that reads
     * it.
     *
     * Two kinds of figure meet here and they are measured differently on purpose:
     *
     * - **Flow** figures count what happened during a window and carry the period
     *   filter — visits recorded, follow-ups that came due, surveys collected,
     *   complaints raised. These are the figures a period can change.
     * - **Snapshot** figures describe the state of the clinic at this moment and
     *   are never period-filtered — the follow-ups still waiting, the complaints
     *   still open, how many clinics, doctors and patient files there are. "Open
     *   complaints in June" is not a backlog, and a backlog is what an operations
     *   dashboard is for.
     *
     * A null period means all time, which is what the dashboard showed before it
     * had a period control: with no period, every flow figure is unscoped and
     * every number matches the all-time one exactly.
     *
     * The rates are computed here rather than in the view so a figure and the
     * rate derived from it can never disagree.
     *
     * @return array<string, mixed>
     */
    public function summary(?Period $period = null): array
    {
        $current = $this->flowSummary($period);

        /*
         * The comparison window is measured by the same code as the window it is
         * compared against. A second implementation of "completed visits" for the
         * previous period is the one thing that would guarantee the two numbers
         * eventually disagree.
         */
        $previous = $period === null ? [] : $this->flowSummary($period->previous());

        return [
            ...$current,
            ...$this->snapshotSummary(),
            ...$this->listingSummary(),
            'period' => $period,
            'comparisonPeriod' => $period?->previous(),
            'periodPresets' => Period::presets(),
            'metrics' => $this->metrics($current, $previous),
        ];
    }

    /**
     * The figures the period filter moves.
     *
     * @return array<string, mixed>
     */
    private function flowSummary(?Period $period): array
    {
        return [
            ...$this->visitFlow($period),
            ...$this->followUpFlow($period),
            ...$this->surveyFlow($period),
            ...$this->complaintFlow($period),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function visitFlow(?Period $period): array
    {
        $visitStats = $this->withinPeriod(Visit::query(), $period, self::VISIT_DATE)
            ->selectRaw("
                COUNT(*) AS total,
                COALESCE(SUM(visit_status = 'completed'), 0) AS completed,
                COALESCE(SUM(visit_status = 'created'), 0) AS scheduled,
                COALESCE(SUM(visit_status = 'cancelled'), 0) AS cancelled
            ")
            ->first();

        $totalVisits = (int) $visitStats->total;
        $completedVisits = (int) $visitStats->completed;

        return [
            'totalVisits' => $totalVisits,
            'completedVisits' => $completedVisits,
            'scheduledVisits' => (int) $visitStats->scheduled,
            'cancelledVisits' => (int) $visitStats->cancelled,
            'completionRate' => $totalVisits > 0
                ? round(($completedVisits / $totalVisits) * 100, 1)
                : 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function followUpFlow(?Period $period): array
    {
        $followupStats = $this->withinPeriod(FollowUp::query(), $period, self::FOLLOW_UP_DATE)
            ->selectRaw("
                COUNT(*) AS total,
                COALESCE(SUM(status = 'scheduled'), 0) AS scheduled,
                COALESCE(SUM(status = 'done'), 0) AS done,
                COALESCE(SUM(status = 'missed'), 0) AS missed,
                COALESCE(SUM(status = 'cancelled'), 0) AS cancelled
            ")
            ->first();

        $total = (int) $followupStats->total;
        $done = (int) $followupStats->done;
        $cancelled = (int) $followupStats->cancelled;

        /*
         * Compliance is measured against the follow-ups that came due and were
         * not called off. Measuring it against every follow-up would let the
         * clinic raise its own score by cancelling the ones it was going to miss.
         */
        $dueFollowups = $total - $cancelled;

        return [
            'dueFollowups' => $dueFollowups,
            'doneFollowups' => $done,
            'missedFollowups' => (int) $followupStats->missed,
            'cancelledFollowups' => $cancelled,
            'followUpCompletionRate' => $dueFollowups > 0
                ? round(($done / $dueFollowups) * 100, 1)
                : 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function surveyFlow(?Period $period): array
    {
        $surveyStats = $this->withinPeriod(Survey::query(), $period, self::SURVEY_DATE)
            ->selectRaw('
                COUNT(*) AS total,
                COALESCE(AVG(rating), 0) AS average_rating,
                COALESCE(SUM(rating = 5), 0) AS rating_5,
                COALESCE(SUM(rating = 4), 0) AS rating_4,
                COALESCE(SUM(rating = 3), 0) AS rating_3,
                COALESCE(SUM(rating = 2), 0) AS rating_2,
                COALESCE(SUM(rating = 1), 0) AS rating_1
            ')
            ->first();

        $totalSurveys = (int) $surveyStats->total;
        $rating5Count = (int) $surveyStats->rating_5;
        $rating4Count = (int) $surveyStats->rating_4;
        $rating2Count = (int) $surveyStats->rating_2;
        $rating1Count = (int) $surveyStats->rating_1;

        return [
            'totalSurveys' => $totalSurveys,
            'avgRating' => round((float) $surveyStats->average_rating, 1),
            'rating5Count' => $rating5Count,
            'rating4Count' => $rating4Count,
            'rating3Count' => (int) $surveyStats->rating_3,
            'rating2Count' => $rating2Count,
            'rating1Count' => $rating1Count,
            'lowRatingSurveysCount' => $rating1Count + $rating2Count,
            'positiveRate' => $totalSurveys > 0
                ? round((($rating5Count + $rating4Count) / $totalSurveys) * 100, 1)
                : 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function complaintFlow(?Period $period): array
    {
        $complaintStats = $this->withinPeriod(Complaint::query(), $period, self::COMPLAINT_DATE)
            ->selectRaw("
                COUNT(*) AS total,
                COALESCE(SUM(status = 'new'), 0) AS new_count,
                COALESCE(SUM(status = 'assigned'), 0) AS assigned,
                COALESCE(SUM(status = 'investigating'), 0) AS investigating,
                COALESCE(SUM(status = 'resolved'), 0) AS resolved,
                COALESCE(SUM(status = 'closed'), 0) AS closed,
                COALESCE(SUM(source = 'survey'), 0) AS from_surveys
            ")
            ->first();

        $totalComplaints = (int) $complaintStats->total;
        $resolved = (int) $complaintStats->resolved;
        $closed = (int) $complaintStats->closed;

        return [
            'totalComplaints' => $totalComplaints,
            'newComplaints' => (int) $complaintStats->new_count,
            'assignedComplaints' => (int) $complaintStats->assigned,
            'investigatingComplaints' => (int) $complaintStats->investigating,
            'resolvedComplaints' => $resolved,
            'closedComplaints' => $closed,
            'autoComplaintsFromSurveys' => (int) $complaintStats->from_surveys,

            /*
             * The share of the period's complaints that reached a decision. The
             * view used to divide these itself, which is how a headline figure and
             * the percentage beside it drift apart.
             */
            'complaintResolutionRate' => $totalComplaints > 0
                ? round((($resolved + $closed) / $totalComplaints) * 100, 1)
                : 0,
        ];
    }

    /**
     * The figures that describe the clinic right now and are never period-scoped.
     *
     * @return array<string, mixed>
     */
    private function snapshotSummary(): array
    {
        $totalFollowups = FollowUp::query()->count();

        return [
            'totalFollowups' => $totalFollowups,
            'scheduledFollowups' => FollowUp::query()->scheduled()->count(),
            'overdueFollowups' => FollowUp::query()->overdue()->count(),
            'activeComplaintsCount' => Complaint::query()
                ->whereIn('status', ['new', 'assigned', 'investigating'])
                ->count(),
            ...$this->clinicSummary(),
            ...$this->doctorSummary(),
            ...$this->patientSummary(),
        ];
    }

    /**
     * The lists and tables the dashboard renders, all of them current.
     *
     * @return array<string, mixed>
     */
    private function listingSummary(): array
    {
        return [
            'urgentFollowups' => FollowUp::query()
                ->with([
                    'patient',
                    'visit.doctor',
                ])
                ->where('status', 'scheduled')
                ->orderBy('due_date')
                ->limit(5)
                ->get(),
            'recentVisits' => Visit::query()
                ->with([
                    'patient',
                    'doctor.clinic',
                    'survey',
                    'creator',
                ])
                ->latest('date')
                ->latest('id')
                ->limit(7)
                ->get(),
        ];
    }

    /**
     * The figures that carry a comparison, and the direction that counts as good.
     *
     * The pairs are named rather than derived: a metric is a decision about what
     * is worth comparing and which way it should move. Complaints rising is not
     * good news, and a dashboard that colours every upward arrow green would say
     * that it is.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $previous
     * @return array<string, Metric>
     */
    private function metrics(array $current, array $previous): array
    {
        return [
            'visits' => new Metric(
                'visits',
                'الزيارات المسجلة',
                (int) $current['totalVisits'],
                MetricUnitEnum::COUNT,
                true,
                $this->previousValue($previous, 'totalVisits'),
            ),

            'visitCompletionRate' => new Metric(
                'visitCompletionRate',
                'نسبة إتمام الزيارات',
                (float) $current['completionRate'],
                MetricUnitEnum::PERCENT,
                true,
                $this->previousValue($previous, 'completionRate'),
            ),

            'followUpCompletionRate' => new Metric(
                'followUpCompletionRate',
                'نسبة الوفاء بالمتابعات',
                (float) $current['followUpCompletionRate'],
                MetricUnitEnum::PERCENT,
                true,
                $this->previousValue($previous, 'followUpCompletionRate'),
            ),

            'patientSatisfaction' => new Metric(
                'patientSatisfaction',
                'متوسط تقييم الرضا',
                (float) $current['avgRating'],
                MetricUnitEnum::STARS,
                true,
                $this->previousValue($previous, 'avgRating'),
            ),

            'surveyPositiveRate' => new Metric(
                'surveyPositiveRate',
                'نسبة التقييمات الإيجابية',
                (float) $current['positiveRate'],
                MetricUnitEnum::PERCENT,
                true,
                $this->previousValue($previous, 'positiveRate'),
            ),

            'complaintsRaised' => new Metric(
                'complaintsRaised',
                'الشكاوى المسجلة',
                (int) $current['totalComplaints'],
                MetricUnitEnum::COUNT,
                false,
                $this->previousValue($previous, 'totalComplaints'),
            ),

            'complaintResolutionRate' => new Metric(
                'complaintResolutionRate',
                'نسبة حسم الشكاوى',
                (float) $current['complaintResolutionRate'],
                MetricUnitEnum::PERCENT,
                true,
                $this->previousValue($previous, 'complaintResolutionRate'),
            ),
        ];
    }

    /**
     * The same figure over the comparison window, or null when there is none.
     *
     * @param  array<string, mixed>  $previous
     */
    private function previousValue(array $previous, string $key): int|float|null
    {
        return array_key_exists($key, $previous) ? $previous[$key] : null;
    }

    /**
     * Restrict a query to the window, on the column that dates that record.
     *
     * Both ends of the window are inclusive: a period ending on the 30th includes
     * work recorded at any hour of the 30th.
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    private function withinPeriod(Builder $query, ?Period $period, string $column): Builder
    {
        if ($period === null) {
            return $query;
        }

        return $query->whereBetween($column, [$period->from, $period->to]);
    }

    /**
     * @return array<string, mixed>
     */
    private function clinicSummary(): array
    {
        $clinicStats = Clinic::query()
            ->selectRaw("
                COUNT(*) AS total,
                COALESCE(SUM(status = 'active'), 0) AS active
            ")
            ->first();

        return [
            'totalClinics' => (int) $clinicStats->total,
            'activeClinics' => (int) $clinicStats->active,
            'clinicsLoad' => Clinic::query()
                ->withCount([
                    'doctors',
                ])
                ->orderByDesc('doctors_count')
                ->limit(6)
                ->get(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function doctorSummary(): array
    {
        $doctorStats = Doctor::query()
            ->selectRaw("
                COUNT(*) AS total,
                COALESCE(SUM(status = 'active'), 0) AS active
            ")
            ->first();

        return [
            'totalDoctors' => (int) $doctorStats->total,
            'activeDoctors' => (int) $doctorStats->active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function patientSummary(): array
    {
        $patientStats = Patient::query()
            ->selectRaw("
                COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END),0) AS total,
                COALESCE(
                    SUM(
                        CASE
                            WHEN allergies IS NOT NULL AND allergies != ''
                            THEN 1
                            ELSE 0
                        END
                    ),
                    0
                ) AS allergy_risk
            ")
            ->first();

        return [
            'totalPatients' => (int) $patientStats->total,
            'allergyRiskPatients' => (int) $patientStats->allergy_risk,
        ];
    }
}
