<?php

use App\Enums\RoleEnum;
use App\Models\AuditEvent;
use App\Models\Complaint;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Visit;
use App\Services\ComplaintService;
use App\Services\PatientService;
use App\Services\SurveyService;
use App\Services\VisitService;
use Illuminate\Support\Facades\DB;
use LogicException;

/*
|--------------------------------------------------------------------------
| What the trail records
|--------------------------------------------------------------------------
|
| The audit trail is written by the services that make the change, inside their
| transaction. These tests pin down the four properties that make it evidence:
| it names the actor, it names the attribute that moved, it records nothing that
| did not happen, and it cannot be rewritten afterwards.
|
*/

it('records a visit completion with its actor and the attribute that moved', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $doctor = Doctor::factory()->create();
    $visit = Visit::factory()->recycle([$patient, $doctor, $admin])->create();

    $this->patch(route('visits.status', $visit), ['action' => 'complete_only'])
        ->assertRedirect();

    $event = AuditEvent::query()->where('event', 'visit.completed')->sole();

    expect($event->actor_id)->toBe($admin->id);
    expect($event->subject_type)->toBe(Visit::class);
    expect($event->subject_id)->toBe($visit->id);
    expect($event->after)->toHaveKey('visit_status');
    expect($event->after['visit_status'])->toBe('completed');
    expect($event->before['visit_status'])->toBe('created');
});

it('tags every event one action writes with a single request id', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $doctor = Doctor::factory()->create();
    $visit = Visit::factory()->recycle([$patient, $doctor, $admin])->create();

    $this->patch(route('visits.status', $visit), [
        'action' => 'complete_with_followup',
        'due_date' => now()->addDays(7)->toDateTimeString(),
        'reason' => 'مراجعة نتائج التحاليل',
    ])->assertRedirect();

    $events = AuditEvent::query()->orderBy('id')->get();

    expect($events->pluck('event')->all())->toBe(['follow_up.created', 'visit.completed']);
    expect($events->pluck('request_id')->unique()->count())->toBe(1);
    expect($events->first()->request_id)->not->toBeNull();
    expect($events->first()->ip_address)->not->toBeNull();
});

it('attributes an event to the actor the service was given, not the session user', function () {
    actingAsAdmin();
    $otherAdmin = createUserWithRole(RoleEnum::ADMIN);
    $patient = Patient::factory()->create();

    app(PatientService::class)->update($patient, ['fullname' => 'اسم معدل بقرار إداري'], $otherAdmin->id);

    expect(AuditEvent::query()->where('event', 'patient.updated')->sole()->actor_id)
        ->toBe($otherAdmin->id);
});

it('writes no event for a change that was refused', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $doctor = Doctor::factory()->create();
    $visit = Visit::factory()->recycle([$patient, $doctor, $admin])->create(['visit_status' => 'completed']);

    $this->patch(route('visits.status', $visit), ['action' => 'cancel'])
        ->assertSessionHasErrors('visit');

    expect(AuditEvent::query()->count())->toBe(0);
});

it('rolls the event back with the change it describes', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $doctor = Doctor::factory()->create();

    try {
        DB::transaction(function () use ($patient, $doctor, $admin): void {
            app(VisitService::class)->create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'date' => now()->addDay()->toDateTimeString(),
                'reason' => 'زيارة ألغاها التراجع',
            ], $admin->id);

            throw new RuntimeException('rolled back on purpose');
        });
    } catch (RuntimeException) {
        // The transaction was rolled back on purpose.
    }

    expect(Visit::query()->count())->toBe(0);
    expect(AuditEvent::query()->count())->toBe(0);
});

it('records opening a patient file as an access', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();

    $this->get(route('patients.show', $patient))->assertOk();

    $event = AuditEvent::query()->where('event', 'patient.viewed')->sole();

    expect($event->subject_type)->toBe(Patient::class);
    expect($event->subject_id)->toBe($patient->id);
    expect($event->actor_id)->toBe($admin->id);
    expect($event->request_id)->not->toBeNull();
});

it('records the survey and the complaint a low rating opens', function () {
    $admin = actingAsAdmin();
    $visit = Visit::factory()->completed()->create(['created_by' => $admin->id]);

    app(SurveyService::class)->submit([
        'visit_id' => $visit->id,
        'rating' => 2,
        'comment' => 'انتظار طويل دون توضيح',
    ], $admin->id);

    expect(AuditEvent::query()->orderBy('id')->pluck('event')->all())
        ->toBe(['survey.submitted', 'complaint.created']);
});

it('records a complaint moving to its next stage', function () {
    $admin = actingAsAdmin();
    $complaint = Complaint::factory()->create(['status' => 'assigned']);

    app(ComplaintService::class)->advance($complaint, [], $admin->id);

    $event = AuditEvent::query()->where('event', 'complaint.advanced')->sole();

    expect($event->after['status'])->toBe('investigating');
    expect($event->before['status'])->toBe('assigned');
});

it('records a patient being archived', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();

    app(PatientService::class)->archive($patient, $admin->id);

    $event = AuditEvent::query()->where('event', 'patient.archived')->sole();

    expect($event->subject_id)->toBe($patient->id);
    // Exactly the two columns that moved: the date cast on `birthdate` must not
    // read as a change, and the archive must not be silent.
    expect($event->after)->toHaveKeys(['deleted_at', 'deleted_by']);
    expect($event->after)->toHaveCount(2);
    expect($event->after['deleted_by'])->toBe($admin->id);
});

it('refuses to update or delete a recorded event', function () {
    $event = AuditEvent::factory()->create();

    expect(fn () => $event->update(['event' => 'tampered']))
        ->toThrow(LogicException::class);

    expect(fn () => $event->delete())
        ->toThrow(LogicException::class);

    expect(AuditEvent::query()->whereKey($event->id)->value('event'))->not->toBe('tampered');
});
