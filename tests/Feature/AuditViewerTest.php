<?php

use App\Enums\RoleEnum;
use App\Models\AuditEvent;
use App\Models\Patient;
use App\Models\Visit;

/*
|--------------------------------------------------------------------------
| The screen that reads the trail back
|--------------------------------------------------------------------------
|
| The trail is an administrator's oversight tool: it shows every actor's work,
| including a receptionist's. It exposes no way to write to the log, because a
| log that can be written from a screen is not an audit log.
|
*/

it('shows the trail to an administrator', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();

    AuditEvent::factory()
        ->forActor($admin)
        ->forSubject($patient)
        ->create(['event' => 'patient.updated']);

    $this->get(route('audit.index'))
        ->assertOk()
        ->assertSee('سجل التدقيق والوصول')
        ->assertSee('patient.updated')
        ->assertSee('ملف مريض')
        ->assertSee($admin->name);
});

it('is closed to a receptionist', function () {
    actingAsReceptionist();

    $this->get(route('audit.index'))->assertForbidden();
});

it('filters the trail by event name', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $visit = Visit::factory()->create();

    AuditEvent::factory()->forActor($admin)->forSubject($patient)->create(['event' => 'patient.updated']);
    AuditEvent::factory()->forActor($admin)->forSubject($visit)->create(['event' => 'visit.created']);

    $this->get(route('audit.index', ['event' => 'visit.created']))
        ->assertOk()
        ->assertViewHas('events', fn ($events): bool => $events->pluck('event')->all() === ['visit.created']);
});

it('filters the trail by record type', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $visit = Visit::factory()->create();

    AuditEvent::factory()->forActor($admin)->forSubject($patient)->create(['event' => 'patient.updated']);
    AuditEvent::factory()->forActor($admin)->forSubject($visit)->create(['event' => 'visit.created']);

    $this->get(route('audit.index', ['subject_type' => Visit::class]))
        ->assertOk()
        ->assertViewHas('events', fn ($events): bool => $events->pluck('subject_type')->unique()->all() === [Visit::class]);
});

it('filters the trail by actor', function () {
    $admin = actingAsAdmin();
    $otherAdmin = createUserWithRole(RoleEnum::ADMIN);
    $patient = Patient::factory()->create();

    AuditEvent::factory()->forActor($admin)->forSubject($patient)->create();
    AuditEvent::factory()->forActor($otherAdmin)->forSubject($patient)->create();

    $this->get(route('audit.index', ['actor_id' => $otherAdmin->id]))
        ->assertOk()
        ->assertViewHas('events', fn ($events): bool => $events->pluck('actor_id')->unique()->all() === [$otherAdmin->id]);
});

it('exposes no route that writes to the trail', function () {
    actingAsAdmin();

    $this->post(route('audit.index'))->assertStatus(405);
    $this->put(route('audit.index'))->assertStatus(405);
    $this->delete(route('audit.index'))->assertStatus(405);
});
