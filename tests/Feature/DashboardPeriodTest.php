<?php

use App\Metrics\Period;
use App\Models\Complaint;
use App\Models\FollowUp;
use App\Models\Visit;
use App\Services\DashboardService;
use Carbon\CarbonImmutable;

/*
|--------------------------------------------------------------------------
| The dashboard over a reporting period
|--------------------------------------------------------------------------
|
| Two kinds of figure meet on this page and they are deliberately measured
| differently: flow figures count what happened inside a window, snapshot
| figures describe the clinic right now. Every test below pins down which is
| which, because a period filter applied to a backlog turns it into a different
| number without changing its name.
|
*/

function junePeriod(): Period
{
    return Period::between(
        CarbonImmutable::parse('2026-06-01'),
        CarbonImmutable::parse('2026-06-30'),
    );
}

it('counts every visit when no period is selected', function () {
    Visit::factory()->create(['date' => '2026-06-10 10:00:00', 'visit_status' => 'completed']);
    Visit::factory()->create(['date' => '2026-05-10 10:00:00', 'visit_status' => 'completed']);
    Visit::factory()->create(['date' => '2026-07-02 10:00:00', 'visit_status' => 'completed']);

    $summary = app(DashboardService::class)->summary();

    expect($summary['totalVisits'])->toBe(3);
    expect($summary['period'])->toBeNull();
    // With no window there is nothing to compare against, so no trend is drawn.
    expect($summary['metrics']['visits']->hasComparison())->toBeFalse();
});

it('counts only the visits whose clinical date falls inside the period', function () {
    Visit::factory()->create(['date' => '2026-06-10 10:00:00', 'visit_status' => 'completed']);
    Visit::factory()->create(['date' => '2026-06-20 10:00:00', 'visit_status' => 'created']);
    Visit::factory()->create(['date' => '2026-05-10 10:00:00', 'visit_status' => 'completed']);
    Visit::factory()->create(['date' => '2026-07-02 10:00:00', 'visit_status' => 'completed']);

    $summary = app(DashboardService::class)->summary(junePeriod());

    expect($summary['totalVisits'])->toBe(2);
    expect($summary['completedVisits'])->toBe(1);
    expect($summary['scheduledVisits'])->toBe(1);
    expect($summary['completionRate'])->toBe(50.0);
});

it('compares the period with the same number of days before it', function () {
    Visit::factory()->create(['date' => '2026-06-10 10:00:00']);
    Visit::factory()->create(['date' => '2026-06-20 10:00:00']);
    // The comparison window for June is 2 May – 31 May.
    Visit::factory()->create(['date' => '2026-05-10 10:00:00']);

    $metric = app(DashboardService::class)->summary(junePeriod())['metrics']['visits'];

    expect($metric->value)->toBe(2);
    expect($metric->previous)->toBe(1);
    expect($metric->trendLabel())->toBe('+1 (+100.0%)');
});

it('keeps the live backlog out of the period filter', function () {
    // The follow-up is still waiting, and it is due after the window closes: it
    // belongs to the backlog, not to June's workload.
    FollowUp::factory()->create([
        'status' => 'scheduled',
        'due_date' => '2026-07-15 09:00:00',
    ]);

    $summary = app(DashboardService::class)->summary(junePeriod());

    expect($summary['scheduledFollowups'])->toBe(1);
    expect($summary['dueFollowups'])->toBe(0);
});

it('measures follow-up compliance against the follow-ups that came due and were not cancelled', function () {
    foreach ([['done', '2026-06-05 09:00:00'], ['done', '2026-06-12 09:00:00'], ['missed', '2026-06-18 09:00:00']] as [$status, $dueDate]) {
        FollowUp::factory()->create([
            'status' => $status,
            'due_date' => $dueDate,
            'completed_at' => $status === 'done' ? $dueDate : null,
        ]);
    }

    // Cancelling a follow-up must not be able to raise the score.
    FollowUp::factory()->create(['status' => 'cancelled', 'due_date' => '2026-06-20 09:00:00']);

    $summary = app(DashboardService::class)->summary(junePeriod());

    expect($summary['dueFollowups'])->toBe(3);
    expect($summary['doneFollowups'])->toBe(2);
    expect($summary['followUpCompletionRate'])->toBe(66.7);
});

it('measures complaint resolution over the complaints raised in the period', function () {
    Complaint::factory()->create(['status' => 'resolved', 'created_at' => '2026-06-03 10:00:00']);
    Complaint::factory()->create(['status' => 'resolved', 'created_at' => '2026-06-11 10:00:00']);
    Complaint::factory()->create(['status' => 'closed', 'created_at' => '2026-06-17 10:00:00']);
    Complaint::factory()->create(['status' => 'new', 'created_at' => '2026-06-25 10:00:00']);
    Complaint::factory()->create(['status' => 'new', 'created_at' => '2026-05-02 10:00:00']);

    $summary = app(DashboardService::class)->summary(junePeriod());

    expect($summary['totalComplaints'])->toBe(4);
    expect($summary['complaintResolutionRate'])->toBe(75.0);
});

it('reports zeroed rates rather than dividing by zero on an empty register', function () {
    $summary = app(DashboardService::class)->summary(junePeriod());

    expect($summary['totalVisits'])->toBe(0);
    expect($summary['completionRate'])->toBe(0);
    expect($summary['followUpCompletionRate'])->toBe(0);
    expect($summary['complaintResolutionRate'])->toBe(0);
});

it('renders the period control with all time selected by default', function () {
    actingAsAdmin();

    $this->get(route('dashboard.index'))
        ->assertOk()
        ->assertSee('فترة التقرير')
        ->assertSee('كل الفترات — بدون مقارنة')
        ->assertSee('الزيارات المسجلة');
});

it('renders the comparison for a selected period', function () {
    actingAsAdmin();

    Visit::factory()->create(['date' => '2026-06-10 10:00:00']);
    Visit::factory()->create(['date' => '2026-06-20 10:00:00']);
    Visit::factory()->create(['date' => '2026-05-10 10:00:00']);

    $this->get(route('dashboard.index', [
        'preset' => Period::CUSTOM,
        'from' => '2026-06-01',
        'to' => '2026-06-30',
    ]))
        ->assertOk()
        ->assertSee('المقارنة:')
        ->assertSee('+1 (+100.0%)');
});

it('refuses a custom period that does not name both of its dates', function () {
    actingAsAdmin();

    $this->get(route('dashboard.index', ['preset' => Period::CUSTOM]))
        ->assertSessionHasErrors(['from', 'to']);
});

it('refuses a period that ends before it starts', function () {
    actingAsAdmin();

    $this->get(route('dashboard.index', [
        'preset' => Period::CUSTOM,
        'from' => '2026-06-30',
        'to' => '2026-06-01',
    ]))->assertSessionHasErrors('to');
});

it('refuses a period it does not recognise', function () {
    actingAsAdmin();

    $this->get(route('dashboard.index', ['preset' => 'last_year']))
        ->assertSessionHasErrors('preset');
});

it('is still closed to a receptionist', function () {
    actingAsReceptionist();

    $this->get(route('dashboard.index'))->assertForbidden();
});
