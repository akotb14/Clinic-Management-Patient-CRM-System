# Future Features Roadmap — Clinical Care Center (Medical Audit & Patient CRM)

> **Status:** in progress. Features marked **DONE** under **Delivery status** below have been
> implemented, verified and committed; every other feature below is still a proposal.
>
> **Baseline read:** the repository at commit `c22e655` (clean working tree, 2026-11-26).
>
> **Method.** Every feature below was chosen after reading the application itself, in this order of
> authority: the schema in [`database/migrations`](../database/migrations), the workflow code in
> [`app/Services`](../app/Services), the read models in [`app/Queries`](../app/Queries), the
> authorization in [`app/Policies`](../app/Policies) and
> [`database/seeders/RolePermissionSeeder.php`](../database/seeders/RolePermissionSeeder.php), the
> route table in [`routes`](../routes), the screens in [`resources/views`](../resources/views), and
> the existing documentation ([`README.md`](../README.md),
> [`business-analysis.md`](../business-analysis.md)). Where a suggestion continues something the
> project already recorded as intended but unbuilt — §13 of `business-analysis.md`, or the README's
> *Documented but not implemented* list — that is stated on the feature itself rather than presented
> as a new idea.

## Delivery status

Completed work, recorded as it lands. A feature is marked **DONE** only once its tests pass on the
branch that holds it; pending features are left untouched and carry no status line.

| Feature | Status | Branch | Commits | Verification |
| --- | --- | --- | --- | --- |
| `AN-01` + `AN-08` — period-scoped dashboard with a tested metric layer | **DONE** | `feature/period-scoped-dashboard` | `219389a` implementation · `867579f` styling and this roadmap | `php artisan test --compact`: 211 passed / 730 assertions · `pint`: clean · 2026-11-26 |
| `CRM-07` — patient 360 timeline | **DONE** | `feature/patient-360-timeline` | `9045cdf` | `php artisan test --compact`: 217 passed / 757 assertions · `pint`: clean · 2026-11-26 |
| `SEC-02` — append-only audit trail of changes and record views | **DONE** | `feature/audit-trail` | `e30ee3b` | `php artisan test --compact`: 233 passed / 806 assertions · `pint`: clean · 2026-11-26 |

---

## Contents

1. [How to read this document](#1-how-to-read-this-document)
2. [The baseline — what already exists](#2-the-baseline--what-already-exists)
3. [Twelve architectural facts that shape every choice below](#3-twelve-architectural-facts-that-shape-every-choice-below)
4. [Platform foundations (prerequisites)](#4-platform-foundations-prerequisites)
5. [Feature catalogue](#5-feature-catalogue)
   - [5.1 Advanced CRM and healthcare](#51-advanced-crm-and-healthcare)
   - [5.2 AI-powered features](#52-ai-powered-features)
   - [5.3 Patient accounts and patient portal](#53-patient-accounts-and-patient-portal)
   - [5.4 Mobile application](#54-mobile-application)
   - [5.5 Security, permissions and automation](#55-security-permissions-and-automation)
   - [5.6 Analytics and reporting](#56-analytics-and-reporting)
6. [The 10 best features, ranked](#6-the-10-best-features-ranked)
7. [The 3 features that would make this project stand out](#7-the-3-features-that-would-make-this-project-stand-out)
8. [Suggested sequencing](#8-suggested-sequencing)
9. [Explicitly not proposed (boundary of this roadmap)](#9-explicitly-not-proposed-boundary-of-this-roadmap)
10. [Risks and decisions only the product owner can make](#10-risks-and-decisions-only-the-product-owner-can-make)

---

## 1. How to read this document

Each feature carries five fields:

| Field | Meaning |
| --- | --- |
| **Value** | The business or clinical outcome it produces, and who feels it. |
| **Approach** | How it lands *in this codebase* — the tables, services, policies and routes it touches. |
| **Complexity** | `Low` — one service, one migration, one screen. `Medium` — a table plus a service plus a screen plus tests. `High` — schema, state machine, authorization and cross-module effects. |
| **Priority** | `P1` next, `P2` soon, `P3` later. Priority means "value against the current product", not "urgency of a bug". |
| **Depends on** | Feature IDs that must land first, otherwise the work gets redone. |

Complexity assumes the conventions this repository already enforces: business rules in
[`app/Services`](../app/Services) inside `DB::transaction()` with `lockForUpdate()`, filtering in
[`app/Queries`](../app/Queries), validation in Form Requests with Arabic messages, one policy per
model, and Pest feature tests with factories. A feature that ignores those conventions is more
expensive than the estimate here, not less.

---

## 2. The baseline — what already exists

Stated explicitly so this document cannot be mistaken for a wish list that ignores the shipped app.
**Every item in this table exists and works, and is therefore not proposed again anywhere below.**

| Area | Already shipped (verified) |
| --- | --- |
| Authentication | Session login by `username`, ID regeneration, logout invalidation, two login rate-limit buckets ([`AuthController`](../app/Http/Controllers/AuthController.php), [`LoginRequest`](../app/Http/Requests/LoginRequest.php)) |
| Roles | Two roles (`Admin`, `Receptionist`) and 38 permissions ([`RoleEnum`](../app/Enums/RoleEnum.php), [`PermissionEnum`](../app/Enums/PermissionEnum.php)) |
| Patients | Full demographics, blood group, free-text allergies and chronic diseases, emergency contact, generated `mrn`, unique phone, search, status filter, archive/restore with `deleted_by`, per-patient visit history |
| Clinics | Departments with status; deletion blocked while doctors remain |
| Doctors | Consultant records with specialty, `schedule_days` free text, status, soft delete; visit history still resolves archived doctors |
| Visits | `created → completed / cancelled`; completion can create the visit's follow-up in the same transaction; closed visits are frozen against edit and delete; filters |
| Follow-ups | One per visit (`follow_ups.visit_id` is unique); transitions `scheduled → done / cancelled`, `missed → scheduled / cancelled`, `cancelled → scheduled`; completion writes the outcome note under a row lock |
| Surveys | One per completed visit, rating 1–5 plus comment; rating `< 3` opens a complaint in the same transaction; surveys that produced a complaint cannot be deleted |
| Complaints | `new → assigned → investigating → resolved → closed` with assignment, stage advance, reopen, resolution note, filters and tiles |
| Dashboard | Admin-only all-time KPIs and tables for every module ([`DashboardService`](../app/Services/DashboardService.php)) |
| Localization | Arabic-only RTL interface with Arabic framework validation messages ([`lang/ar`](../lang/ar)) |
| Errors | Branded 403, 404, 419, 429, 500 |
| Automation | One scheduled command, `followups:update-overdue`, every minute ([`routes/console.php`](../routes/console.php)) |
| Quality | Pest feature suite, a MySQL row-lock concurrency harness ([`tests/Concurrency`](../tests/Concurrency)), an eager-loading test, a localization test |
| Data model care | Composite indexes for the hot list queries; soft deletes on patients/doctors/users; attribution columns `created_by` / `updated_by` / `deleted_by` everywhere |

---

## 3. Twelve architectural facts that shape every choice below

These are consequences of the shipped design. Each one either creates an opportunity or caps a
feature, and they are referenced by ID from the catalogue.

| # | Fact | Consequence for this roadmap |
| --- | --- | --- |
| **AF-1** | **No API layer at all.** There is no `routes/api.php`, and neither Sanctum nor Passport is installed. | Mobile, portal and any integration must wait on `FND-01`. |
| **AF-2** | **Doctors are data rows, not accounts.** `doctors` has no `user_id`; the only roles are `Admin` and `Receptionist`. | Every clinical action is currently transcribed by front-desk staff. `CRM-03` is the unlock. |
| **AF-3** | **A follow-up cannot exist without a visit.** `follow_ups.visit_id` is `unique()` and constrained. | There is no recall for a patient who has no visit — annual reviews, chronic-disease checks, vaccination due. `CRM-06`. |
| **AF-4** | **Allergies and chronic diseases are 255-character strings.** | They cannot be filtered, listed or alerted on; the dashboard already resorts to a `TRIM(...) != ''` string hack to count "allergy risk" ([`DashboardService::patientSummary()`](../app/Services/DashboardService.php)). `CRM-05`. |
| **AF-5** | **`doctors.schedule_days` is a 500-character string.** | There is no structured availability, so no slot generation, no conflict detection and no patient-facing booking. `CRM-02`. |
| **AF-6** | **A visit has no duration and no `no_show` state.** `visits.date` is a `dateTime`, statuses are `created / completed / cancelled`. | No-show rate — the single most-used clinic operations metric — is currently unmeasurable. `CRM-01`. |
| **AF-7** | **The dashboard is all-time only.** `DashboardService::summary()` takes no period; `business-analysis.md` §16.9 records "a reporting-period control" as needing a backend change. | `AN-01` is the highest value-to-effort item in this document. |
| **AF-8** | **No charting library is installed.** KPI cards render progress bars; `components/dashboard/chart-card.blade.php` exists but is referenced nowhere. | Trends over time are invisible. `AN-02`. |
| **AF-9** | **No queue users.** `QUEUE_CONNECTION=database` and the `jobs` table exist, but no `ShouldQueue` class, no `app/Jobs`, no `app/Notifications`, no `app/Mail`, no events or listeners. | Any asynchronous feature (reminders, AI, exports) needs `FND-02` — a worker that actually runs. |
| **AF-10** | **Patient feedback is entered by staff.** Recorded as an assumption in `business-analysis.md` §14. | The data has an interviewer-bias problem at its root. `POR-03` addresses the cause, not a symptom. |
| **AF-11** | **Caching is uncoordinated.** `clinics.all`, `doctors_counts` and `doctors_counts_by_clinic` each use a hand-written `Cache::remember` with a manual `flush…()` sibling, on a `database` cache store. | Several features below add aggregates; they should land on one invalidation strategy (`AN-08`) instead of a fourth hand-written key. |
| **AF-12** | **Single organisation by design.** `business-analysis.md` §14: clinics are departments, not tenants; `config/permission.php` has `'teams' => false`. | Multi-branch (`CRM-09`) is a product decision, not a task — and Spatie's teams feature is already available if the answer is yes. |

---

## 4. Platform foundations (prerequisites)

These are not features a clinic will ask for; they are the load-bearing walls that several features
below stand on. Building a dependent feature before its foundation means building it twice.

### FND-01 — Versioned REST API with Sanctum token abilities

- **Value:** The gateway to the mobile application, the patient portal, WhatsApp/reminder
  integrations and any future partner. Also forces the business rules that today live only inside
  HTTP controllers to become genuinely reusable.
- **Approach:** Add `routes/api.php` under a `v1` prefix, install Sanctum through the normal
  approval path, issue personal access tokens whose **abilities are the existing `PermissionEnum`
  values** so a token can never exceed the staff member's role, reuse
  [`app/Services`](../app/Services) and [`app/Queries`](../app/Queries) unchanged so the row-lock and
  state-machine rules are not duplicated, and return Eloquent API Resources. The README already
  states the intended convention: versioning plus API Resources unless existing routes say
  otherwise.
- **Complexity:** High · **Priority:** P2 (P1 the moment mobile or portal is funded) · **Depends on:** —
- **Note:** The interesting engineering here is not the routes. It is proving the existing
  concurrency guarantees still hold when the caller is a token instead of a session, and adding API
  tests that mirror [`tests/Concurrency`](../tests/Concurrency).

### FND-02 — A real queue worker and an outbox

- **Value:** Reminders, AI calls and export generation are all unacceptable to run inside a web
  request. Today nothing consumes the `jobs` table (AF-9).
- **Approach:** Introduce `app/Jobs`, add `queue:work` (or Horizon) to the documented run
  instructions alongside the scheduler the README already documents, set retry/backoff and
  `failed_jobs` visibility, and persist an outbox row for anything the clinic must not silently
  lose (a reminder, a message). Idempotency keys so a retried job never double-sends.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** —
- **Verification:** a test asserting a job is queued rather than executed inline, plus a failing-job
  path test.

### FND-03 — Domain events with a single write path

- **Value:** The service layer is already the only place state changes ([`app/Services`](../app/Services)).
  Making that explicit lets the audit trail, notifications and analytics all subscribe to the same
  facts instead of each re-reading the database.
- **Approach:** Dispatch domain events **inside** `DB::transaction()` after the locked write —
  `VisitCompleted`, `FollowUpMissed`, `ComplaintRaised`, `SurveySubmitted` — and use
  `DB::afterCommit()` for listeners that must not run on a rolled-back transaction. No listener may
  write domain state; listeners project, notify or log.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** —
- **Verification:** a test that an event is not dispatched when the transaction rolls back.

### FND-04 — Email and SMS/WhatsApp channel abstraction

- **Value:** One interface, several channels, so a reminder policy is written once. `.env.example`
  ships `MAIL_MAILER=log`, so no real message has ever left this application.
- **Approach:** `app/Notifications` with a `PatientChannel` abstraction resolving to
  SMS or WhatsApp Cloud API by patient preference, a template registry holding the Arabic message
  bodies as versioned templates, per-channel delivery receipts, and a documented provider
  configuration in `config/services.php`. Failures go to the outbox from `FND-02`.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** FND-02
- **Note:** This is deliberately provider-neutral. The target market's habit is phone-first, so
  WhatsApp/SMS is the channel that matters; email is the fallback, not the default.

### FND-05 — CI pipeline and static-analysis gate

- **Value:** The repository already has real assets to protect: a Pest suite, a concurrency harness
  and a localization test. None of them run automatically on a change.
- **Approach:** A CI workflow running `vendor/bin/pint --test`, the Pest suite, and a static analyzer
  at a level the codebase already satisfies; a coverage floor; the concurrency harness as a
  separate, explicitly-opted job because it needs MySQL.
- **Complexity:** Low · **Priority:** P1 · **Depends on:** —
- **Why P1:** cheapest credibility in the whole document, and it protects the audit trail and portal
  work that follows.

### FND-06 — Feature flags and a safe migration path

- **Value:** Several features change the shape of data the clinic already relies on (structured
  allergies, follow-ups without a visit, patient login). Shipping them without a way to turn them
  off is how a demo project breaks its own demo.
- **Approach:** A small `config/features.php` plus an `@feature` Blade directive and a service-level
  guard; every new screen reachable only behind a flag until its backfill is verified.
- **Complexity:** Low · **Priority:** P2 · **Depends on:** —

---

## 5. Feature catalogue

### 5.1 Advanced CRM and healthcare

---

#### CRM-01 — No-show tracking and a measurable attendance rate
- **Value:** Turns the clinic's most consequential unknown into a number. Every downstream decision
  — reminders, overbooking, doctor utilisation, patient reliability — is guesswork today (AF-6).
- **Approach:** Add `no_show` to the visit state machine reachable only from `created` under
  `lockForUpdate()`, exactly as `cancel` is written in
  [`VisitService::changeStatus()`](../app/Services/VisitService.php); add a `duration_minutes`
  column; extend [`VisitQuery`](../app/Queries/VisitQuery.php) and the dashboard tiles; keep
  `no_show` terminal, mirroring the `done` terminality already enforced for follow-ups.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** —
- **Verification:** transition test for every legal and illegal move into `no_show`; a feature test
  that a no-show visit cannot be completed afterwards.

#### CRM-02 — Structured doctor scheduling and slot generation
- **Value:** The precondition for booking, reminders and conflict prevention. A clinic cannot
  promise a patient a time it cannot prove is free (AF-5).
- **Approach:** Replace the `schedule_days` string with `doctor_schedules` (doctor, weekday, start,
  end, slot length, clinic, effective window) plus `doctor_time_off`; generate candidate slots in a
  service; enforce "no two visits for one doctor at the same instant" with a database-level guard
  rather than a validation rule alone; keep `schedule_days` as a generated summary so no screen
  breaks during migration.
- **Complexity:** High · **Priority:** P1 · **Depends on:** —
- **Note:** The conflict rule is the interesting part: a `unique` index on
  `(doctor_id, scheduled_at)` where the visit is not cancelled is the only version that survives two
  receptionists clicking at once.

#### CRM-03 — Doctor accounts and a doctor workspace
- **Value:** Today a doctor has no login, so a receptionist transcribes clinical notes and owns the
  data's accuracy (AF-2). Giving doctors an identity also makes "who recorded this outcome" a real
  answer rather than an inference.
- **Approach:** Add a nullable, unique `doctors.user_id`; add a `Doctor` role to
  [`RoleEnum`](../app/Enums/RoleEnum.php) and a permission set to
  [`PermissionEnum`](../app/Enums/PermissionEnum.php) through the existing
  [`RolePermissionSeeder`](../database/seeders/RolePermissionSeeder.php); add policies that scope a
  doctor to their own visits and follow-ups; a `role:Doctor` area that reuses the existing layout.
  The existing requirement that assigning a role requires the right permission
  ([`UserService::create()`](../app/Services/UserService.php)) extends naturally here.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** —
- **Verification:** a doctor cannot open another doctor's visit or patient file; a doctor cannot
  reach the dashboard; the last-administrator protections are unaffected.

#### CRM-04 — Structured clinical record: diagnoses, prescriptions, vitals
- **Value:** Moves the application from clinic CRM toward a clinical record. A "reason" string cannot
  answer "every diabetic patient on this drug", which is the question a real clinic eventually asks.
- **Approach:** `diagnoses` (visit, coded + free-text description, primary/secondary),
  `prescriptions` with `prescription_items`, and `vitals` (blood pressure, temperature, pulse,
  weight, height, oxygen saturation, BMI as an accessor, not a column). All hang off `visit_id`,
  inherit the frozen-visit rule, get one policy each, and print through the existing patient-file
  print pattern.
- **Complexity:** High · **Priority:** P2 · **Depends on:** CRM-03 (recording them is a clinician's job)
- **Note:** Deliberately *not* proposed: a full EMR, lab integration or imaging. The scope here is
  what a clinic CRM needs to stop being a scheduling tool, nothing more.

#### CRM-05 — Structured allergies and chronic conditions
- **Value:** An allergy the software cannot query is an allergy that cannot raise an alert. Also
  removes the string-matching aggregate that currently stands in for a real model (AF-4).
- **Approach:** `patient_allergies` (substance, reaction, severity, verified by whom, verified when)
  and `patient_conditions`; a backfill that parses the existing free-text values with a
  human-reviewed mapping table rather than a silent guess; keep a denormalized summary string on
  `patients` so the patient header and print views are unchanged; a patient-summary chip that warns
  at visit creation.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** —
- **Verification:** the existing `allergyRiskPatients` dashboard figure stays numerically identical
  after the backfill — that assertion is the migration's safety net.

#### CRM-06 — Recall engine, decoupled from visits
- **Value:** The commercial heart of a CRM: bringing a patient back who has no appointment. Today
  structurally impossible, because a follow-up requires a visit (AF-3).
- **Approach:** Make `follow_ups.visit_id` nullable with a `source` enum (`visit`, `recall`,
  `program`) and preserve the one-per-visit rule as a **partial** unique index so nothing in
  [`FollowUpService`](../app/Services/FollowUpService.php) changes meaning; add recall programmes
  (annual review, chronic disease check, vaccination due) with interval rules; a scheduled scan
  modelled on the existing
  [`UpdateOverdueFollowUps`](../app/Console/Commands/UpdateOverdueFollowUps.php) command; a recall
  worklist screen for the front desk.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** FND-02, FND-04 (a recall nobody is told about is a report)
- **Note:** SQLite (the default local connection) has no partial index; the rule must be enforced in
  the service with a test that runs on both connections.

#### CRM-07 — Patient 360 timeline
- **Status:** **DONE** — `feature/patient-360-timeline`, commit `9045cdf`. Delivered as described, with
  four notes: the service returns documented array shapes rather than a DTO class, following the
  convention the other services use; the list is bounded at the newest 40 entries with all-time counts,
  so a longer history still reports its real size, and it needs no pagination; each entry carries its
  model so the view gates the link with that record's own policy; and **documents are not part of it** —
  `CRM-10` does not exist yet, so the timeline covers the four registers that do and will pick documents
  up when that feature lands.
- **Value:** One screen that answers "what is this patient's whole relationship with us" — visits,
  follow-ups, surveys, complaints, documents, in chronological order. The patient file shows visit
  history only.
- **Approach:** A `PatientTimeline` service that merges the existing records into one DTO list
  (no new tables, no new queries per record type beyond the eager loads already present), rendered by
  one Blade component with the existing badge conventions.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** —
- **Why it is P1:** it needs no schema change, reuses data that already exists, and is the single
  most persuasive screen to show someone who has thirty seconds to judge the project.

#### CRM-08 — Complaint categories, severity and an SLA clock
- **Value:** Turns the complaint module from a to-do list into a promise. `resolved_at` and
  `closed_at` are already recorded
  ([`complaints` migration](../database/migrations/2026_10_25_025752_create_complaints_table.php)) —
  nothing currently defines what "late" means, so the timestamps cannot be acted on.
- **Approach:** Add `category`, `severity` and a derived `due_at` computed at creation from a policy
  table; an overdue scan analogous to the follow-up scan; escalation on breach; a "due today / overdue"
  tile beside the existing complaint tiles. Keep the
  [`ComplaintService`](../app/Services/ComplaintService.php) transitions exactly as they are — the
  clock observes, it never advances a status.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** CRM-12 (categories come from the same classification)

#### CRM-09 — Multi-branch (facility) support
- **Value:** Only worth doing if the product is meant for a group rather than one clinic. The current
  design is explicitly single-organisation (AF-12).
- **Approach:** `facilities` plus `facility_id` on clinics, patients, visits and staff; a scoping
  layer; either a global scope with an explicit bypass for administrators or Spatie's teams feature
  (`config/permission.php` already exposes `'teams' => false` and the migration already handles the
  team column). Per-branch authorization rather than per-branch filtering, or a receptionist in one
  branch will still be able to open another branch's patient by URL.
- **Complexity:** High · **Priority:** P3 (product decision first) · **Depends on:** —
- **Note:** This is the change with the widest blast radius in the document. It touches every query,
  every policy and every aggregate. Do not start it casually.

#### CRM-10 — Patient documents, lab results and attachments
- **Value:** The physical folder is the main reason clinics stay on paper. Digitising it is usually
  the top request after scheduling.
- **Approach:** `patient_documents` (patient, optional visit, type, title, issued date, issuing
  lab) with files on a **private** disk and time-limited signed URLs; a polymorphic `attachments`
  table if complaints and audits later need files too; MIME and size validation, per-type allow-lists,
  soft delete, and a retention rule. Never a public path, never a raw storage URL in a view.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** —
- **Verification:** a test asserting an unauthenticated request to a document URL is refused and that
  a signed URL expires.

#### CRM-11 — Consent and data-processing register
- **Value:** Consent is the legal basis for holding health data, and "we recorded consent, here is
  when and with what evidence" is a question every serious clinic buyer asks.
- **Approach:** `patient_consents` (type: treatment, data processing, communication channels;
  granted at; withdrawn at; evidence document) with a policy gate on clinical views where the type
  requires it, and consent status surfaced on the patient file and the portal.
- **Complexity:** Low · **Priority:** P2 · **Depends on:** CRM-10 (evidence files)

#### CRM-12 — Complaint and survey taxonomy
- **Value:** Free text cannot be counted. "Forty percent of complaints are waiting time" is a
  management action; "here are forty complaint titles" is not.
- **Approach:** A controlled vocabulary table for themes (waiting time, staff conduct, cleanliness,
  billing, clinical outcome), attached to complaints and survey insights, with a management screen.
  Deliberately a small, human-curated list — not an open taxonomy.
- **Complexity:** Low · **Priority:** P2 · **Depends on:** —
- **Note:** This is the reporting backbone for `AI-01`, `AI-02`, `AN-06` and `CRM-08`. Build it
  before any of them, or each will invent its own category strings.

---

### 5.2 AI-powered features

Two ground rules govern every item in this section, and they are not negotiable for health data:

1. **Human-in-the-loop.** No model changes a status, assigns an owner, or writes into a clinical
   field unsupervised. AI output is a *draft* or a *signal* that a staff member confirms, and the
   confirmation is attributed to that staff member exactly as any other change is.
2. **Governed data flow.** Nothing leaves the application without a processing agreement and an
   explicit decision about patient identifiers. Prefer sending de-identified text (no `mrn`, no
   phone, no full name) and store the model, prompt version and output on the record so a result can
   be explained a year later. See `AI-10`.

---

#### AI-01 — Arabic sentiment and theme classification of survey comments
- **Value:** The only quality signal in the app today is `rating < 3`
  ([`SurveyService::submit()`](../app/Services/SurveyService.php)). A four-star survey whose comment
  says the waiting room was unbearable never opens a complaint, and Arabic comments are never read
  in aggregate at all.
- **Approach:** A queued job on submission producing a structured result (themes from `CRM-12`,
  sentiment, urgency, whether a complaint should be raised), stored in `survey_insights` and surfaced
  beside the existing rating badge; the complaint threshold stays where it is, with the classifier
  able to *raise* a case for human review rather than open a complaint itself.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** FND-02, CRM-12
- **Verification:** a fixed Arabic evaluation set with expected labels, run in CI; the job must fail
  safe — a classification failure records the survey and raises nothing.

#### AI-02 — Complaint triage assistance
- **Value:** Complaints sit in `new` until a human assigns them, and severity is currently implicit
  in whoever reads it first. Triage is exactly the kind of judgement a model can pre-sort and a
  human can correct in two seconds.
- **Approach:** On creation, propose category (`CRM-12`), severity and a suggested assignee based on
  current workload and past similar cases; the assignee screen pre-fills the suggestion and records
  whether it was accepted, which is the feedback signal that lets the suggestions be measured.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** AI-01, CRM-08
- **Note:** Keep the existing
  [`ComplaintService::assign()`](../app/Services/ComplaintService.php) rules authoritative — the model
  proposes a name, the service still decides whether the move is legal at all.

#### AI-03 — Arabic natural-language search over the registers
- **Value:** The current search is `LIKE` across a handful of columns
  ([`PatientQuery`](../app/Queries/PatientQuery.php), [`VisitQuery`](../app/Queries/VisitQuery.php) —
  including `whereHas` subqueries for doctor and creator names). "Everyone with a penicillin allergy
  who missed a follow-up last month" is not expressible today.
- **Approach:** Two tiers, and the cheap one first. **Tier 1:** translate the Arabic question into a
  structured filter using the existing query classes, show the interpreted filter as editable chips
  before running it — auditable, no new index infrastructure, and it fails visibly rather than
  silently. **Tier 2:** semantic search over visit text and notes with embeddings and a vector index,
  only once Tier 1 proves people use it.
- **Complexity:** Medium (Tier 1) / High (Tier 2) · **Priority:** P2 · **Depends on:** —
- **Note:** Tier 1 is the honest recommendation. A filter you can read is worth more to a clinic
  manager than a ranked list they have to trust.

#### AI-04 — Draft clinical and outcome notes in Arabic
- **Value:** Receptionists compose follow-up outcome notes and doctors write visit notes in Arabic
  under time pressure; the drafts are short and inconsistent as a result.
- **Approach:** Generate a draft from the visit reason, prior visits, vitals and the follow-up reason,
  pre-fill the textarea marked as a draft, and record the generation on the record. Never auto-save
  and never auto-complete the follow-up — the existing completion endpoint requires a human's
  outcome note, and that requirement is a feature.
- **Complexity:** Medium · **Priority:** P3 · **Depends on:** CRM-04, AI-10

#### AI-05 — No-show risk scoring with explainable drivers
- **Value:** Enables the two actions that actually reduce no-shows — reminding the right patients and
  not overbooking the wrong slots.
- **Approach:** Start with a transparent rules-and-weights score (lead time, prior no-shows, weekday,
  doctor, distance if an address can be geocoded), computed nightly into a `no_show_score` column;
  expose the drivers, not just the number. Move to a learned model only when `CRM-01` has produced
  enough history to validate one.
- **Complexity:** Medium (rules) / High (learned) · **Priority:** P3 · **Depends on:** CRM-01, CRM-02
- **Note:** This is the clearest example in the document of a feature that is *impossible* before its
  data exists. Scoring no-shows before no-shows are recorded is theatre.

#### AI-06 — Follow-up due-date and recall interval suggestion
- **Value:** Due dates are currently chosen by hand, so follow-up intervals are inconsistent between
  receptionists and across a patient's own history.
- **Approach:** A protocol table mapping visit reason to a default interval, with a free-text reason
  resolved to the nearest protocol by the same classifier used in `AI-01`. The suggestion pre-fills
  the existing due-date field; the human still submits it.
- **Complexity:** Low · **Priority:** P2 · **Depends on:** CRM-12

#### AI-07 — Arabic voice dictation for notes
- **Value:** Arabic typing is the bottleneck in every one of these workflows; speaking is not.
- **Approach:** Browser `MediaRecorder` in the existing Blade forms, upload to a queued transcription
  job, insert the transcript into the textarea for editing. Audio is processed and discarded unless a
  retention decision says otherwise.
- **Complexity:** Medium · **Priority:** P3 · **Depends on:** FND-02, AI-10

#### AI-08 — Retrieval-grounded policy assistant for complaint investigators
- **Value:** Investigators need the clinic's own policy and previous resolutions while writing a
  resolution note, and consistency between similar cases is what patients notice.
- **Approach:** Ingest the clinic's policy documents (reusing `CRM-10` storage), chunk and embed,
  answer **only** from retrieved passages with citations, and refuse when retrieval is empty. The
  answer is a draft in the resolution field, never a saved resolution.
- **Complexity:** High · **Priority:** P3 · **Depends on:** CRM-10, AI-10

#### AI-09 — Executive summary of the reporting period
- **Value:** A manager reads the dashboard's numbers but not the *why*. A short Arabic narrative
  generated from the same period aggregates — what moved, what regressed — is the difference between
  a dashboard and a briefing.
- **Approach:** Generate strictly from the period aggregates produced by `AN-01` (numbers in, prose
  out), store it with the period so it is reproducible, and label it as a draft.
- **Complexity:** Low · **Priority:** P2 · **Depends on:** AN-01
- **Note:** Cheapest AI feature in this document, because the structured input it needs already
  exists.

#### AI-10 — AI governance: evaluation, redaction and an audit trail
- **Value:** An AI feature without this is a liability in a clinic, and a reviewer notices the absence
  immediately. This is what separates "I called a model" from "I deployed a model in a regulated
  domain".
- **Approach:** One `AiInvocation` record per call (provider, model, prompt template version, token
  cost, latency, outcome, acting user, subject record) written by a single gateway class; a redaction
  step that strips patient identifiers before any outbound call; a versioned Arabic prompt registry;
  a fixed evaluation set per feature with a pass threshold in CI; a documented provider-processing
  decision; and a per-feature kill switch (`FND-06`) so one bad release can be disabled without a
  rollback.
- **Complexity:** Medium · **Priority:** P1 (before the second AI feature, not after the first) · **Depends on:** —
- **Why P1:** retrofitting governance across five shipped AI features costs several times what
  building it once costs.

---

### 5.3 Patient accounts and patient portal

**The one rule that governs this whole section:** patients must never authenticate through the staff
`web` guard. Every policy in [`app/Policies`](../app/Policies) and every `@can` in the views assumes
a staff `User`. A patient session on that guard would inherit whatever the guards and policies do not
explicitly deny. Patients therefore get a **separate guard and provider**, a separate route group, a
separate layout, and their own read models — not a third role.

#### POR-01 — Patient authentication with a separate guard
- **Value:** The precondition for self-service, and the second side of a two-sided product. Today the
  only authenticated actor in the system is a staff member.
- **Approach:** A `patients` guard with its own provider and password broker; identity verified by
  phone + OTP given the unique, phone-validated patient record
  ([`BasePatientRequest`](../app/Http/Requests/PatientRequests/BasePatientRequest.php) already
  normalizes through `propaganistas/laravel-phone`); separate rate limits on OTP request and verify
  (the staff login throttles in [`LoginRequest`](../app/Http/Requests/LoginRequest.php) are not
  inherited); session isolation so a patient session can never satisfy a staff policy; and a
  deliberately minimal portal layout.
- **Complexity:** High · **Priority:** P1 · **Depends on:** FND-01, POR-05
- **Verification:** this is the feature that most deserves an adversarial test suite — that a patient
  session cannot reach a single staff route, and that a staff session cannot reach a portal route as
  a patient.

#### POR-02 — Patient-visible visit history and follow-up instructions
- **Value:** The most common phone call to a clinic is "when is my next appointment and what was I
  told to do".
- **Approach:** Portal read models scoped by the authenticated patient's id and by nothing else — a
  separate query path, not the staff queries with a filter applied, so a missing filter cannot leak.
  Explicitly exclude soft-deleted and cross-patient records, and test that exclusion directly.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** POR-01

#### POR-03 — Patient-submitted satisfaction surveys through a signed one-time link
- **Value:** The highest-leverage fix in the document. Feedback is currently entered by the staff who
  delivered the service (AF-10), which undermines the credibility of the app's flagship quality
  loop — the very loop that opens complaints automatically. Letting the patient answer on their own
  device changes the validity of the data, not just the convenience.
- **Approach:** A signed, expiring URL per completed visit
  (`URL::temporarySignedRoute`), one submission per visit enforced at the database level (the `unique`
  on `surveys.visit_id` already guarantees it), a nullable `submitted_via` column so staff-entered
  and patient-entered surveys remain distinguishable in reporting, and the existing
  [`SurveyService::submit()`](../app/Services/SurveyService.php) transaction reused so the
  rating-below-3 complaint still opens atomically. Delivery through `FND-04`; the link, not the app,
  is the interface — no portal account required for this one.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** FND-04, FND-02
- **Verification:** a test that an expired or tampered signature is refused, that a second submission
  for the same visit is refused, and that a low rating still opens exactly one complaint.

#### POR-04 — Appointment requests from the portal
- **Value:** Closes the loop with `CRM-02`: the patient asks, the desk confirms. Removes the phone
  call without removing the human decision.
- **Approach:** An `appointment_requests` table feeding a staff review queue — **not** auto-confirmed
  visits, because the visit state machine, the slot conflict guarantee and the freeze rules all assume
  a staff member creates the visit; auto-confirmation would bypass every one of them.
- **Complexity:** Medium · **Priority:** P3 · **Depends on:** POR-01, CRM-02

#### POR-05 — Consent and communication preferences
- **Value:** Opt-in per channel and per purpose is both a legal requirement and an operational one —
  a reminder sent on a channel the patient never reads is worse than no reminder.
- **Approach:** Portal screen over `CRM-11` consents plus per-channel preferences; the notification
  layer (`FND-04`) refuses to send without a matching active consent. Build it with `POR-01`, not
  after, because it gates everything the portal is for.
- **Complexity:** Low · **Priority:** P1 · **Depends on:** CRM-11

#### POR-06 — Patient-raised complaints and issue reports
- **Value:** The complaint register currently accepts `survey` and `manual` sources only
  ([`complaints` migration](../database/migrations/2026_10_25_025752_create_complaints_table.php)) —
  it cannot represent a complaint the patient filed themselves.
- **Approach:** Add `portal` to the source enum and route portal submissions through the existing
  [`ComplaintService::create()`](../app/Services/ComplaintService.php) path so status, attribution and
  triage behave identically to every other complaint.
- **Complexity:** Low · **Priority:** P2 · **Depends on:** POR-01, CRM-12

#### POR-07 — Patient document and lab-result access
- **Value:** "Can you send me my results" is a daily phone call.
- **Approach:** Portal view over `CRM-10` documents, filtered to types the clinic marks
  patient-visible, served through short-lived signed URLs, with a read receipt recorded (which is
  also an access-log entry — see `SEC-02`).
- **Complexity:** Medium · **Priority:** P3 · **Depends on:** POR-01, CRM-10

---

### 5.4 Mobile application

The order here matters more than the features: **API first, then the cheapest client that proves it,
then — only if it earns its place — a native app.** A native app built before `FND-01` means the
business rules get reimplemented on the client, and the row-locking discipline this repository is
built around is exactly the kind of thing that silently does not survive that.

#### MOB-01 — Installable staff PWA
- **Value:** A receptionist walks the clinic. The interface is already responsive — the project's own
  presentation set includes mobile screenshots — so this is largely packaging.
- **Approach:** Web app manifest, icons, a service worker with an app-shell cache, and an "add to
  home screen" prompt; keep the existing Blade screens as the surface. The genuinely hard part is
  offline queueing, which is `MOB-04` and should be a separate decision.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** —
- **Why not native:** the existing server-rendered RTL screens already work on a phone. A native
  rewrite would cost an order of magnitude more for a benefit that has not been demonstrated yet.

#### MOB-02 — Mobile API contracts and token scoping
- **Value:** The mobile-specific half of `FND-01`: proving a token can do exactly what its owner's
  role allows, and nothing more.
- **Approach:** Map token abilities onto the existing [`PermissionEnum`](../app/Enums/PermissionEnum.php)
  values one-to-one, a per-token rate limiter, cursor pagination for the registers, and a
  device-registration endpoint feeding `MOB-03`. Contract tests that assert a receptionist token is
  refused every admin-only route — the same assertions the browser suite already makes, made again
  at the API boundary.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** FND-01

#### MOB-03 — Push notifications for assignments and due follow-ups
- **Value:** A complaint assigned to you, or a follow-up due in an hour, should reach you without
  anyone opening the dashboard.
- **Approach:** A `device_tokens` table, Laravel notifications over FCM, dispatched from the domain
  events in `FND-03` through the queue in `FND-02`; store delivery outcomes so "was the assignee
  actually told" is answerable.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** FND-01, FND-02, FND-03

#### MOB-04 — Offline tolerance for the front desk
- **Value:** Clinics lose connectivity. A receptionist who cannot record that a patient arrived will
  write it on paper, and the record then diverges from paper forever.
- **Approach:** Scope it deliberately: queue *creations* offline (a patient arriving, a follow-up
  completion) with client-generated idempotency keys so a replay is safe, and **refuse** offline
  edits to existing records — the freeze rules and row-lock transitions cannot be honoured without a
  server. Surface a pending-sync indicator with explicit conflict reporting.
- **Complexity:** High · **Priority:** P3 · **Depends on:** FND-01, MOB-01
- **Note:** The honest scope boundary — creations yes, transitions no — is what makes this shippable
  rather than a rewrite of the state machine on the client.

#### MOB-05 — QR patient check-in
- **Value:** Front-desk speed, and fewer wrong-patient selections — the costliest clerical error in a
  clinic, and the one the unique `mrn` was invented for.
- **Approach:** Render the `mrn` as a QR code on the patient file and on a printed card; scan from the
  PWA camera to open visit creation with the patient pre-selected. Reuses the `patient_id` query
  parameter [`VisitController`](../app/Http/Controllers/VisitController.php) already supports.
- **Complexity:** Low · **Priority:** P3 · **Depends on:** MOB-01

#### MOB-06 — Native client (Flutter or React Native)
- **Value:** Real, but only after a mobile web client has shown it is worth the maintenance.
- **Approach:** Built on `FND-01` + `MOB-02`, sharing the versioned API. Ship it only when a concrete
  requirement — offline depth, camera, biometrics — cannot be met by `MOB-01`.
- **Complexity:** High · **Priority:** P3 · **Depends on:** FND-01, MOB-02
- **Recommendation:** treat this as a decision to be earned, not a roadmap item to be scheduled.

---

### 5.5 Security, permissions and automation

#### SEC-01 — `Doctor`, `Nurse`, `Auditor` and `Branch Manager` roles with a permission matrix
- **Value:** The application is named for a medical audit product, yet has no auditor role, no
  clinical role and no manager role. Complaint investigation, clinical recording and read-only
  oversight are all currently performed by whatever the two existing roles allow.
- **Approach:** Extend [`RoleEnum`](../app/Enums/RoleEnum.php) and
  [`PermissionEnum`](../app/Enums/PermissionEnum.php), define each role's permission set explicitly
  in [`RolePermissionSeeder`](../database/seeders/RolePermissionSeeder.php) (the current seeder
  builds the receptionist set by *subtracting* from admin — with four roles that becomes unreadable;
  switch to an explicit per-role allow-list), and add a read-only Auditor who can see everything and
  change nothing. Keep the last-administrator protection intact and extend the idea: the last account
  holding any critical permission cannot be stripped of it.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** —
- **Verification:** a permission matrix test asserting every role against every route, so a new route
  cannot be added without a decision about who may reach it.

#### SEC-02 — Append-only audit trail, including read access
- **Status:** **DONE** — `feature/audit-trail`, commit `e30ee3b`. Delivered as described, with two
  corrections to this entry. First, `FND-03` turned out **not** to be a prerequisite: the write has to
  happen inside the transaction, which is incompatible with an `afterCommit` listener, so the
  explicit service call the approach describes is the whole mechanism and an event system would have
  had no consumer. Second, the model refuses `update` and `delete` itself rather than relying on no
  route offering them. Every clinical register is instrumented, opening a patient file records an
  access, and `audit.view` opens a read-only administrator screen. Two diff defects were found by the
  tests and fixed: `getOriginal()` on a freshly created model omits untouched columns, and a date
  attribute compares unequal across a write (`Carbon` versus string).
- **Value:** The README states plainly that there is no audit log; attribution is limited to
  `created_by` / `updated_by`. In health data, "who changed this, and **who viewed this record**" is
  not a nice-to-have — it is the control that makes every other control meaningful.
- **Approach:** An append-only `audit_events` table written by an explicit service call **inside** the
  existing transactions, where the row lock is already held — capturing actor, action, subject,
  before/after diff, request id, IP and user agent. Model-event observers are the tempting shortcut
  and the wrong one: they cannot see the pre-lock state that the transitions in
  [`FollowUpService`](../app/Services/FollowUpService.php) and
  [`ComplaintService`](../app/Services/ComplaintService.php) rely on. Add a separate patient-record
  read log for clinical views. Neither table is ever updated or deleted, and no UI path may write to
  them directly.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** FND-03
- **Note:** Whether to use `spatie/laravel-activitylog` or an in-house table is a real decision —
  the package saves the plumbing, the in-house table gives the read log and the diff format the
  clinic actually needs. Either way, requires dependency approval.
- **Verification:** a test asserting no update or delete route exists for the log, and that a change
  made through each service produces exactly one event with the correct diff.

#### SEC-03 — Two-factor authentication and session management
- **Value:** An administrator account is the keys to every patient record in the building. The README
  lists 2FA and a session screen as absent — this is the highest-severity gap in the security notes.
- **Approach:** TOTP for Admin (and any role with delete permissions) with recovery codes; a session
  screen over the `sessions` table (`SESSION_DRIVER=database` is already configured) with
  "sign out other devices"; a required re-authentication step before destructive actions
  (patient archive, user deletion, audit-log export). Enforce 2FA by policy per role rather than
  per user preference.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** —
- **Verification:** the login flow must be tested with and without 2FA, including the throttle
  interaction — the existing rate limiters must still count failed second factors.

#### SEC-04 — Password lifecycle: reset UI, first-login change, policy
- **Value:** The README documents that there is no password reset UI, so the only way to reset a
  password is at the database. The seeded administrator credential lives in
  [`RolePermissionSeeder`](../database/seeders/RolePermissionSeeder.php) and is documented as
  demo-only.
- **Approach:** A reset flow on the `username` identity with a real mail driver configured
  (`MAIL_MAILER=log` today), forced change on first login for seeded accounts, a minimum-length and
  breached-password policy, and prevention of reuse of the last N passwords. Consider requiring the
  seeded credential to be changed before the dashboard is reachable, so a deployed instance cannot
  run on a published password.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** FND-04 (mail), SEC-03
- **Verification:** the existing `LoginSecurityTest` extends naturally — a seeded admin must be
  redirected to the change-password screen rather than the dashboard.

#### SEC-05 — PHI protection in storage, logs and debugging
- **Value:** `.env.example` ships `APP_DEBUG=true` and `LOG_LEVEL=debug`, and Telescope is installed.
  A debug-level log or a Telescope payload containing a patient's name, phone and allergies is a data
  breach in a text file, and the risk grows with every feature above.
- **Approach:** `encrypted` casts for the sensitive free-text columns with a blind index for the ones
  that must stay searchable (phone lookup, allergy substance); a Telescope gate plus payload
  redaction, and an explicit production rule that Telescope is never enabled; a log redaction
  processor; and a check in the deployment documentation that `APP_DEBUG=false`. Decide deliberately
  what is *not* encrypted, because encrypting `mrn` would break the search that makes the register
  usable.
- **Complexity:** Medium-High · **Priority:** P2 · **Depends on:** CRM-05 (encrypt structured values, not free text)
- **Verification:** a test asserting a sensitive value is not recoverable from a raw database read,
  and that searchable-after-encryption columns still filter correctly.

#### SEC-06 — Notification and reminder automation
- **Value:** The app can tell staff a follow-up is overdue (`followups:update-overdue`) but has no way
  to tell a **patient** anything. The README's own security section and `business-analysis.md` §13
  both record notifications as unbuilt. This is the difference between a system of record and a
  system that changes behaviour.
- **Approach:** A `reminders` table with a due time, channel, template and state; a
  `notifications:dispatch-due` command scheduled alongside the existing overdue command; **idempotency
  keys so a retried or double-scheduled run never sends twice**; consent checks from `POR-05`; the
  outbox and retry policy from `FND-02`; and a delivery log the front desk can see, because "the system
  says it sent it" is not an answer a clinic manager accepts.
- **Complexity:** Medium-High · **Priority:** P1 · **Depends on:** FND-02, FND-04, POR-05
- **Note:** The scheduler is currently `everyMinute()->withoutOverlapping()` for one command
  ([`routes/console.php`](../routes/console.php)). That pattern is correct and should be kept, but the
  worker and scheduler must now be treated as production infrastructure with monitoring, not a
  convenience run in a terminal.
- **Verification:** a test that running the dispatcher twice sends one message; a test that a
  cancelled or completed follow-up sends none.

#### SEC-07 — Complaint and follow-up escalation rules engine
- **Value:** Overdue work currently depends on someone noticing a filter. Escalation makes lateness
  produce a consequence without human vigilance.
- **Approach:** Declarative rules (trigger, condition, action, recipient) evaluated by the same
  scheduled scan as `SEC-06`; actions are limited to notifying and flagging — never advancing a
  status, to keep the complaint and follow-up state machines single-writer.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** SEC-06, CRM-08

#### SEC-08 — Idempotent writes and double-submit protection
- **Value:** The service layer protects *transitions* with row locks, but nothing protects creation. A
  double-clicked form can create two visits, two patients or two complaints, and the phone-`unique`
  rule is the only accidental guard.
- **Approach:** An `Idempotency-Key` on state-creating endpoints (both web and API) resolving to a
  stored response for a window; unique constraints where the domain genuinely allows them; and
  `updated_at`-based optimistic checks on edits to detected-concurrently-modified records.
- **Complexity:** Low-Medium · **Priority:** P2 · **Depends on:** FND-01 (for the API half)
- **Verification:** an extension to the concurrency harness — the existing workers already provide the
  pattern.

#### SEC-09 — Data retention, purge and anonymisation
- **Value:** Soft-deleted patients keep a unique phone number forever (the `unique` rule ignores the
  soft-delete scope), so a re-registered patient can be blocked by an archived record. Retention is
  also a legal obligation, not just hygiene.
- **Approach:** A `patients:purge-archived` command honouring a configured retention window, moving
  records with clinical history to an anonymised tombstone rather than deleting them (so visit
  history and audit trails stay coherent), releasing the phone number only on a deliberate decision,
  and requiring an explicit approval step with an audit entry.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** SEC-02
- **Note:** This one is subtle and easy to get wrong: the difference between "we deleted the record"
  and "we deleted the record but the audit log still says who did what" is a compliance conversation.
  Decide it explicitly.

#### SEC-10 — Rate limiting and abuse controls beyond login
- **Value:** Login throttling exists and is good. Everything that talks to the outside world — OTP
  requests, signed survey links, portal submissions, exports, AI calls — has no equivalent, and each
  one is either a cost centre or an abuse vector.
- **Approach:** Named limiters per surface (portal OTP per phone and per IP; survey link attempts;
  exports per user per hour; AI calls per user per day), plus a per-token API limiter once `FND-01`
  lands.
- **Complexity:** Low · **Priority:** P2 · **Depends on:** POR-01, FND-01

---

### 5.6 Analytics and reporting

#### AN-01 — Period-scoped dashboard with period-over-period comparison
- **Status:** **DONE** — `feature/period-scoped-dashboard`, commit `219389a` (restyled in `867579f`).
  Delivered close to the approach below, with two deliberate differences: the comparison is rendered
  in a dedicated period strip plus the two KPI cards whose headline is itself a flow figure, rather
  than only through the existing `trend` prop; and flow figures (dated by their own column) are
  separated from snapshot figures (never period-filtered), because filtering a backlog by creation
  date silently turns it into a different number. Follow-up compliance and complaint resolution were
  added as new rates and are now computed only in the service.
- **Value:** The dashboard answers "how are we doing overall" but never "how was last month". A clinic
  runs on periods — payroll, targets, audits. The gap is recorded in the project's own analysis as an
  open question needing a backend change.
- **Approach:** A `Period` value object (from/to, plus the comparison window) accepted by
  [`DashboardService::summary()`](../app/Services/DashboardService.php) and threaded through each
  private summary method; a Form Request validating the range; the existing one-aggregate-per-index
  pattern preserved so no extra queries appear; deltas rendered on the existing KPI cards
  (`resources/views/components/dashboard/kpi-card.blade.php` already accepts a `trend` prop). Keep the
  all-time view as the default so nothing regresses.
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** —
- **Note:** The comparison must read the *previous* window with the same definitions. Two slightly
  different definitions of "completed visit" across two periods is how dashboards lose their
  audience — which is why `AN-08` belongs in the same phase.
- **Verification:** the existing `SurveyStatsTest` pattern extends directly: assert each figure for a
  seeded period and for its comparison window.

#### AN-02 — Trends and charts
- **Value:** Trends are invisible today: no charting library is installed and the KPI cards use
  progress bars. "Are complaints rising?" is currently unanswerable without exporting data by hand.
- **Approach:** Daily and monthly aggregate tables (or on-demand grouped queries where volume allows)
  feeding a lightweight chart rendered in Blade with RTL-aware axis direction; move the unused
  `components/dashboard/chart-card.blade.php` into service or delete it; keep charts on the same
  period object as `AN-01`.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** AN-01
- **Note:** RTL charts are not a translation exercise: axis direction, tooltip anchoring and legend
  order all differ. Budget for it explicitly rather than discovering it in review.

#### AN-03 — Per-doctor and per-clinic scorecards
- **Value:** Doctors and clinics exist as entities but are only counted. The questions a clinic owner
  actually asks — who has the worst no-show rate, whose patients complain most, whose follow-ups are
  never completed — have no answer.
- **Approach:** A scorecard aggregate per doctor per period (visits completed, cancellations,
  no-show rate, average rating, complaints per hundred visits, follow-up completion rate, average
  complaint resolution time), materialised nightly where the volume justifies it and computed
  on-demand otherwise; drill-down from the existing clinic-load table.
- **Complexity:** Medium-High · **Priority:** P1 · **Depends on:** CRM-01 (no-show rate), AN-01
- **Note:** Rate metrics need minimum-volume guards, or a doctor with three visits tops the quality
  league table. State the guard in the UI, not just the code.

#### AN-04 — Arabic exports (Excel/CSV and print-ready PDF)
- **Value:** Clinic managers live in spreadsheets and auditors want paper. The README lists exports as
  unbuilt, and the patient file already has a `window.print()` button, so the print expectation
  exists even though nothing supports it properly.
- **Approach:** Streamed XLSX/CSV with Arabic headers and correct RTL column order, a shared print
  stylesheet for the patient file and period reports, exports generated through the queue
  (`FND-02`) with a signed download link that expires, and an audit entry per export (`SEC-02` —
  a bulk export of patient data is exactly the event that must be recorded).
- **Complexity:** Medium · **Priority:** P1 · **Depends on:** AN-01, SEC-02
- **Note:** A spreadsheet-exports package is the kind of dependency the project's conventions require
  approval for; the streamed-CSV path needs no new dependency at all and covers most of the value.

#### AN-05 — Follow-up and recall compliance funnel
- **Value:** The clinic's core promise is "we will follow up with you". Whether that promise is kept is
  currently only countable, not measurable by cohort or over time.
- **Approach:** Funnel aggregates over the existing follow-up data (scheduled → done / missed, with
  `completed_at` and `due_date` already recorded), reported by cohort month of the originating visit,
  plus a recall-response rate once `CRM-06` exists.
- **Complexity:** Medium · **Priority:** P2 · **Depends on:** AN-01, CRM-06

#### AN-06 — Complaint SLA and turnaround reporting
- **Value:** Resolution time is the number a clinic can promise and be held to. `resolved_at` and
  `closed_at` are stored but never reported on.
- **Approach:** Average and 90th-percentile time from `created_at` to `resolved_at`, reopen rate,
  breach rate against `CRM-08` due dates, breakdown by category (`CRM-12`) and by assignee, with a
  small-numbers guard.
- **Complexity:** Low-Medium · **Priority:** P2 · **Depends on:** CRM-08, AN-01

#### AN-07 — Patient-experience index with defensible definitions
- **Value:** The dashboard reports `avgRating` and a `positiveRate` (5s and 4s). That is a fine start
  and a poor headline: it is not NPS, and calling a 1–5 average "NPS" would be a definition a reviewer
  can dismantle in one question.
- **Approach:** Define the index explicitly — a CSAT-style positive rate on the existing 1–5 scale,
  plus average rating, distribution and trend — and document the definition in the UI. Only introduce
  a true NPS if the scale itself moves to 0–10 as a deliberate survey-design decision, which is a
  product change, not a reporting one.
- **Complexity:** Low · **Priority:** P2 · **Depends on:** AN-01, AI-01 (theme breakdown)

#### AN-08 — Metric definitions as tested code
- **Status:** **DONE** — `feature/period-scoped-dashboard`, commit `219389a`. Delivered as
  `app/Metrics` (`Period`, `Metric`) and `MetricUnitEnum`, with the definitions living as named,
  individually documented metrics in `DashboardService::metrics()` rather than as one class per
  metric: a second aggregator beside the service would have re-created the two-definitions problem
  this feature exists to prevent. The data dictionary is the docblock on each metric and on the
  service, since this repository does not carry documentation files outside the ones requested.
  Covered by 23 unit tests and 13 feature tests.
- **Value:** The project already shows the instinct — `DashboardService` computes rates in the service
  specifically so "a figure and the rate derived from it can never disagree". Several features above
  add more rates, and that guarantee is exactly what erodes first.
- **Approach:** An `app/Metrics` namespace where each metric is a small class with one definition and
  one unit test asserting it against a seeded fixture; the dashboard, reports and exports all read
  from it; a published data dictionary so a KPI has exactly one meaning.
- **Complexity:** Low-Medium · **Priority:** P1 (do it in the same phase as `AN-01`) · **Depends on:** —
- **Note:** This is the least glamorous item in the document and the one that keeps the analytics
  credible a year from now.

#### AN-09 — Cached aggregate invalidation strategy
- **Value:** Three hand-written cache keys with manual flush siblings already exist (AF-11). Features
  here add several aggregate endpoints, and each new hand-written key is a future stale number.
- **Approach:** Versioned cache tags or a single `AggregateCache` service with explicit dependency
  declarations ("this aggregate depends on visits and surveys"), plus an invalidation call from the
  domain events in `FND-03` rather than from each service that happens to mutate a model.
- **Complexity:** Low-Medium · **Priority:** P2 · **Depends on:** FND-03

#### AN-10 — De-identified aggregate datasets for audit and research
- **Value:** The application's own name promises a medical-audit product, and audit work is
  fundamentally aggregate: patterns by clinic, by period, by category, never by patient.
- **Approach:** A read-only export built from the metrics layer with k-anonymity thresholds, no
  identifiers, no free text, and an audit entry per export. It doubles as the deliverable for the
  audit module in `§7`.
- **Complexity:** Medium · **Priority:** P3 · **Depends on:** AN-08, SEC-02

---

## 6. The 10 best features, ranked

Ranked by value delivered against effort and risk *in this codebase* — not by ambition. Each one is
justified by something verified in the repository, and the first four need no new dependency at all.

| # | Feature | Why it earns its place | Complexity | Priority |
| --- | --- | --- | --- | --- |
| 1 | **`AN-01` + `AN-08`** — period-scoped dashboard with tested metric definitions | The project's own analysis records the missing period control as an open question needing a backend change. It is the most-requested missing capability, it needs no new tables and no new dependency, and everything else in reporting builds on it. | Medium | P1 · **DONE** |
| 2 | **`CRM-07`** — patient 360 timeline | No schema change, no new dependency, reuses data and eager loads that already exist — and it is the screen that best communicates what the application already knows about a patient. Highest value per hour of work in the document. | Medium | P1 · **DONE** |
| 3 | **`SEC-02`** — append-only audit trail (changes **and** record views) | The README states plainly that no audit log exists. In health data this is the control that makes every other control mean something, and it is the item a clinical buyer or a technical reviewer asks about first. | Medium | P1 · **DONE** |
| 4 | **`SEC-06` + `FND-02`/`FND-04`** — reminder automation over WhatsApp/SMS with an outbox | The application can tell staff a follow-up is overdue but can never tell a patient anything. This converts it from a system of record into a system that changes patient behaviour — the commercial core of a CRM. | Medium-High | P1 |
| 5 | **`POR-03`** — patient-submitted surveys via signed one-time links | Fixes the validity of the app's flagship quality loop, which today is entered by the staff who delivered the service. Small, self-contained, and it changes what the survey data *means*. | Medium | P1 |
| 6 | **`CRM-01` + `CRM-02`** — no-show state, visit duration and structured scheduling | No-show rate is the standard clinic operations metric and it is currently unmeasurable; structured availability is the precondition for booking, reminders and risk scoring. Largest single capability gain in the CRM half. | Medium + High | P1 |
| 7 | **`SEC-01` + `CRM-03`** — Doctor/Nurse/Auditor roles and doctor accounts | Doctors are data rows with no login, so every clinical record is transcribed by front-desk staff. Adding the missing actor fixes a data-quality problem at its source and makes the permission model reflect a real clinic. | Medium | P1 |
| 8 | **`AI-01` + `AI-10` + `CRM-12`** — Arabic survey classification, with governance built in first | The only quality signal today is a rating threshold; Arabic comments are never read in aggregate. Building the governance layer (`AI-10`) alongside the first model is what makes the later AI features safe to add at all. | Medium | P1 |
| 9 | **`AN-03`** — per-doctor and per-clinic scorecards | Turns entities the app already stores into the questions a clinic owner actually asks. Needs `CRM-01` for one metric, which is why it sits after it rather than beside it. | Medium-High | P1 |
| 10 | **`FND-01` + `MOB-02`** — versioned API with token abilities mapped to existing permissions | The gateway: mobile, portal and integrations all pass through it, and building it forces the business rules out of the controllers and into a genuinely reusable service layer. | High | P2 |

**Just outside the top ten, and worth doing soon:** `AN-04` (Arabic exports — the print expectation
already exists in the patient file), `CRM-05` (structured allergies — an unqueryable allergy cannot
raise an alert), `SEC-03`/`SEC-04` (2FA and password lifecycle — highest-severity items in the
project's own security notes), `CRM-10` (patient documents), `CRM-06` (recall engine — the commercial
heart of a CRM, gated behind notifications to be useful).

---

## 7. The 3 features that would make this project stand out

This is a portfolio project, so the question is not only "what is useful" but "what demonstrates
judgement that is hard to fake". Three candidates do that, and each is grounded in something the
repository already does well.

### 1. Complete the medical-audit half the repository is named for

The project is called a *Medical Audit & Patient CRM*. The CRM half is genuinely built, well-tested
and unusually careful about concurrency; the audit half — audit templates with weighted criteria,
audit sessions, Compliant / Partial / Non-compliant / Not-applicable scoring, a manager who finalises
and locks a session, one corrective action per non-compliant answer with an overdue scan — was never
built. `business-analysis.md` §13 records it as intended scope, and the README preserves it as a
deliberate boundary. Building it would complete the product's own promise rather than bolt on an
unrelated module.

**Why it stands out:** it is the deepest workflow in the document — a scoring model, a four-state
corrective-action lifecycle, a maker–checker separation where the finaliser must be a *different*
person from the auditor, and an immutable locked session — and it lands directly on the project's
existing strengths: state machines, row-locked transitions, policies per model and an audit trail.
`AN-10` (de-identified aggregates) is its natural reporting surface. It also demonstrates something
most portfolio projects never touch: designing for a second person's oversight of the first person's
work.

### 2. A real two-sided platform: patient portal with signed-link feedback, on an isolated guard

Every feature in §5.3, taken as one system: a patient authenticates on a **separate guard**, confirms
their next appointment, sees their own visit history and instructions, receives WhatsApp reminders
under a recorded consent, and submits the satisfaction survey that may open a complaint — on their own
device, hours after leaving the clinic, with a one-time signed link that needs no account at all.

**Why it stands out:** the engineering that makes it credible is the part that is easy to skip —
patient identity never enters the staff guard, so a missing policy cannot leak; the survey submission
reuses the existing atomic survey-plus-complaint transaction rather than reimplementing it; the
signed link is expiring, single-use and rate-limited; and the low-rating rule still opens exactly one
complaint. It shows breadth (product thinking across two audiences) and rigour (a security boundary
designed rather than assumed) at the same time, and it visibly improves the *meaning* of data the app
already collects.

### 3. The automation-and-intelligence layer, built with governance first

Recall engine, no-show state, WhatsApp/SMS reminders through an outbox with idempotency keys,
escalation rules, no-show risk scoring with explainable drivers, Arabic survey classification, and
Arabic natural-language search that shows its interpreted filter before it runs — all of it gated by
`AI-10`: one invocation log per model call, identifier redaction before anything leaves the
application, versioned Arabic prompts, a fixed evaluation set in CI, human-in-the-loop at every write,
and a per-feature kill switch.

**Why it stands out:** the features are good, but the *governance* is what proves the judgement. It
demonstrates applied AI in a regulated domain, honest scoping (risk scoring explicitly waits for
no-show data to exist; natural-language search ships the auditable tier first), and the discipline of
building the safety layer before the second feature instead of retrofitting it after the fifth. In an
Arabic-first clinic this is also the layer with the most real-world value per line of code, because
nothing in it can be replaced by a generic SaaS integration.

**A note on the through-line:** all three lean on the same engineering habits this repository already
practises — business rules in services under lock, one policy per model, tests that assert failure
modes — which is precisely what makes them credible rather than decorative.

---

## 8. Suggested sequencing

Ordered so each phase is independently valuable, and so no phase has to be redone.

| Phase | Theme | Items | Why this order |
| --- | --- | --- | --- |
| **0 — Guard rails** | Protect what exists | `FND-05`, `FND-06`, `AN-08` **DONE**, `FND-02`, `FND-03` | Cheapest credibility first. The metric layer and the queue have to exist before anything depends on them. |
| **1 — Depth without new data** | Make the current data answer real questions | `AN-01` **DONE**, `CRM-07` **DONE**, `SEC-02` **DONE**, `AN-04`, `SEC-03`, `SEC-04` | The highest value-to-effort items, none of which requires a new domain concept or a new dependency. Also closes the two highest-severity gaps in the project's own security notes. |
| **2 — The missing actor and the missing metric** | Clinical roles and attendance | `SEC-01`, `CRM-03`, `CRM-01`, `CRM-02`, `CRM-12` | Doctors need accounts before they can record anything; no-show needs to exist before reminders or scoring can target it; the taxonomy has to precede every classification that depends on it. |
| **3 — Reach the patient** | Outbound and inbound contact | `FND-04`, `POR-05`, `SEC-06`, `CRM-06`, `POR-03`, `POR-01`, `POR-02` | Consent and the channel abstraction come before the first message is sent, and the portal's signed-link survey lands before full portal accounts because it delivers value with no new guard to secure. |
| **4 — Intelligence** | Applied AI, governed | `AI-10`, `AI-01`, `AI-09`, `AI-06`, `AI-02`, `AI-03` (tier 1) | Governance first, then one high-value classifier, then the cheap summaries, then the harder search. |
| **5 — Platform** | Scale the surface | `FND-01`, `MOB-02`, `MOB-01`, `MOB-03`, `CRM-10`, `AN-02`, `AN-03` | The API opens mobile, integrations and the portal's next stage; the clinical record and documents extend depth. |
| **6 — Decision-gated** | Only if the product demands it | `CRM-09`, `MOB-04`, `MOB-06`, `POR-04`, `POR-07`, `AI-05`, `AI-07`, `AI-08`, `AN-10`, audit module | Each of these needs a product decision or a precondition that does not exist yet. Sequencing them early would waste the work. |

---

## 9. Explicitly not proposed (boundary of this roadmap)

To keep this document honest about what it is not:

- **Nothing in [§2](#2-the-baseline--what-already-exists) is proposed anywhere above.** Search,
  filters, archive/restore, MRN generation, the visit freeze rule, follow-up transitions, the
  survey-to-complaint transaction, the complaint workflow, the all-time dashboard, login throttling,
  the Arabic RTL interface, error pages and the existing test suite are all shipped. They are
  strengths to build on, and none of them appears as a "future feature".
- **No bug fixes, no refactors and no code-quality cleanups.** The known gaps the README records
  (the mutual-administrator-demotion race, two stale harness scenarios, the timing assertion that can
  report a false failure) are the maintainer's work, not features, and are deliberately absent from
  the catalogue.
- **No rewriting the stack.** No migration to Filament, Inertia, Livewire or a SPA; no replacement of
  the service/query/policy layering; no change to Tailwind, Vite or the Blade component structure.
- **No new dependency is required by ranking items 1–4.** Where a package is the pragmatic choice
  (Sanctum for `FND-01`, an activity-log package for `SEC-02`, a spreadsheet writer for `AN-04`), the
  document says so explicitly and notes that dependencies require approval under this project's
  conventions.
- **No full EMR and no clinical scope creep.** `CRM-04` is scoped to what a clinic CRM needs to stop
  being a scheduling tool — diagnoses, prescriptions, vitals. Lab integration, imaging and
  interoperability standards are not proposed.
- **No English interface.** Adding a locale is a product decision, and the interface ships Arabic-only
  by design (`business-analysis.md` §13).

---

## 10. Risks and decisions only the product owner can make

| # | Decision | Why it cannot be assumed |
| --- | --- | --- |
| 1 | **Does the product target one clinic or a group?** | `CRM-09` is the widest-blast-radius change in this document and it is worthless if the answer is one clinic. The current design assumes a single organisation. |
| 2 | **What is the patient communication channel of record?** | `SEC-06` cannot be specified without it. Email is effectively unused (`MAIL_MAILER=log`); the target market's habit is phone-first, which points at WhatsApp/SMS — but that requires a provider account and a template-approval process outside the codebase. |
| 3 | **What is the lawful basis and retention rule for patient data?** | `SEC-05`, `SEC-09` and `CRM-11` all depend on it. Encrypting the wrong columns breaks the search that makes the register usable; purging the wrong records destroys clinical history or the audit trail that gives it meaning. |
| 4 | **Is a third-party model provider acceptable for patient-derived text?** | `AI-01` and everything after it depends on this. If the answer is no, the AI layer must be self-hosted, which changes the entire cost and complexity profile. If the answer is yes, a processing agreement and the redaction pipeline in `AI-10` are prerequisites, not follow-ups. |
| 5 | **Is the medical-audit half in scope?** | It is the single most portfolio-differentiating feature (§7.1), and it is also the largest single body of work in this document. It either becomes a phase or it is explicitly retired from the product's name. |
| 6 | **What is the minimum-volume guard for per-doctor rates?** | `AN-03` produces misleading league tables without one, and choosing the threshold is a policy decision about how the clinic manages its clinicians — not an engineering one. |

---

*Prepared 2026-11-26 against commit `c22e655`. Read-only analysis: no file, schema, dependency or
configuration in this repository was modified in producing it.*
