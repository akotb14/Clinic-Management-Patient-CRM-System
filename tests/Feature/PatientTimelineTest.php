<?php

use App\Models\Complaint;
use App\Models\Doctor;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\Survey;
use App\Models\Visit;
use App\Services\PatientTimelineService;

/*
|--------------------------------------------------------------------------
| The patient's whole history on one screen
|--------------------------------------------------------------------------
|
| Each register already lists its own records. These tests cover the thing the
| timeline adds: the four registers merged into one chronological list, correct
| across record types, bounded without losing an entry that belongs on screen,
| and never showing another patient's history.
|
*/

it('shows every kind of record on one timeline', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $doctor = Doctor::factory()->create(['fullname' => 'هالة محمود']);

    Visit::factory()->create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'created_by' => $admin->id,
        'date' => '2026-05-01 10:00:00',
        'reason' => 'متابعة ضغط الدم',
    ]);

    FollowUp::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'status' => 'scheduled',
        'due_date' => '2026-05-10 10:00:00',
        'reason' => 'إعادة قياس الضغط بعد أسبوعين',
    ]);

    Survey::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'rating' => 4,
        'comment' => 'الطاقم كان متعاونًا جدًا',
    ]);

    Complaint::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'title' => 'تأخير في تسليم النتائج',
        'description' => 'تأخرت نتائج التحاليل عن الموعد المتفق عليه.',
    ]);

    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertSee('الخط الزمني للعلاقة العلاجية')
        ->assertSee('متابعة ضغط الدم')
        ->assertSee('إعادة قياس الضغط بعد أسبوعين')
        ->assertSee('الطاقم كان متعاونًا جدًا')
        ->assertSee('تأخير في تسليم النتائج')
        ->assertSee('زيارات: 1')
        ->assertSee('متابعات: 1')
        ->assertSee('استبيانات: 1')
        ->assertSee('شكاوى: 1');
});

it('orders the timeline newest first across record types', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();

    Visit::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'date' => '2026-05-20 09:00:00',
        'reason' => 'زيارة أقدم حدث',
    ]);

    FollowUp::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'status' => 'scheduled',
        'due_date' => '2026-06-01 09:00:00',
        'reason' => 'متابعة أحدث من الزيارة',
    ]);

    Survey::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'rating' => 5,
        'comment' => 'استبيان أحدث من المتابعة',
        'created_at' => '2026-06-05 09:00:00',
    ]);

    Complaint::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'title' => 'شكوى هي الأحدث',
        'description' => 'شكوى مسجلة بعد كل ما سبق.',
        'created_at' => '2026-06-10 09:00:00',
    ]);

    // The timeline renders above the visit register, so these first appearances
    // are the timeline's own order.
    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertSeeInOrder([
            'شكوى هي الأحدث',
            'استبيان أحدث من المتابعة',
            'متابعة أحدث من الزيارة',
            'زيارة أقدم حدث',
        ]);
});

it('links each entry to the record it stands for', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();

    $visit = Visit::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'date' => '2026-05-01 10:00:00',
    ]);

    $followUp = FollowUp::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'status' => 'scheduled',
        'due_date' => '2026-05-10 10:00:00',
    ]);

    $survey = Survey::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'rating' => 5,
    ]);

    $complaint = Complaint::factory()->create([
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
    ]);

    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertSee(route('visits.show', $visit))
        ->assertSee(route('follow_ups.show', $followUp))
        ->assertSee(route('surveys.show', $survey))
        ->assertSee(route('complaints.show', $complaint));
});

it('never shows another patient records', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $otherPatient = Patient::factory()->create();

    Visit::factory()->create([
        'patient_id' => $otherPatient->id,
        'created_by' => $admin->id,
        'reason' => 'سبب زيارة يخص مريضًا آخر',
    ]);

    Complaint::factory()->create([
        'patient_id' => $otherPatient->id,
        'created_by' => $admin->id,
        'title' => 'شكوى مريض آخر',
    ]);

    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertDontSee('سبب زيارة يخص مريضًا آخر')
        ->assertDontSee('شكوى مريض آخر');
});

it('bounds the list while reporting the full count', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $doctor = Doctor::factory()->create();

    Visit::factory()->count(45)->recycle([$patient, $doctor, $admin])->create();

    // The bound is read from the service rather than repeated here, so changing
    // it is a one-line change and not a test edit.
    $limit = PatientTimelineService::ENTRY_LIMIT;

    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertViewHas('timeline', fn (array $timeline): bool => count($timeline) === $limit)
        ->assertViewHas('timelineCounts', fn (array $counts): bool => $counts['visit'] === 45)
        ->assertSee("يُعرض آخر {$limit} حدثًا من إجمالي 45");
});

it('keeps the consultant name after the doctor is archived', function () {
    $admin = actingAsAdmin();
    $patient = Patient::factory()->create();
    $doctor = Doctor::factory()->create(['fullname' => 'سعاد فؤاد']);

    Visit::factory()->create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'created_by' => $admin->id,
        'date' => '2026-05-01 10:00:00',
    ]);

    $doctor->delete();

    $this->get(route('patients.show', $patient))
        ->assertOk()
        ->assertSee('د. سعاد فؤاد');
});
