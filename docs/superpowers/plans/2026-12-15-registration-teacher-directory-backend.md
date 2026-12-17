# Makan Backend — Registration, Teacher Profile & Directory Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Complete and harden the Laravel 12 Modular Monolith backend for full multi-guard registration (enforcing mandatory Agent referral for Teachers and Parent-only registration for Under-16 Students), full Teacher Profile setup (including avatar/cover uploads, curricula, stages, languages, experience, draft vs. review submission, and multi-currency pricing), and the public Teachers Directory API.

**Architecture:** Extends the existing `nWidart/laravel-modules` architecture (`Auth`, `Teachers`, `StudentsAndParents`, `Referrals`, `Admin`) without breaking existing Phase 1 contracts. All business rules are enforced at the FormRequest + Service layer with PHPUnit Feature Tests covering every happy path and rejection boundary.

**Tech Stack:** PHP 8.5, Laravel 12, `nWidart/laravel-modules`, `spatie/laravel-medialibrary`, Multi-Guard JWT/Token Auth (`auth.multi`, `auth.optional`), PHPUnit, Laravel Pint.

## Global Constraints

- Follow `Back/AGENTS.md` strictly: explicit return types, PHP 8 constructor property promotion, curly braces on all control structures, `php artisan make:* --no-interaction` where appropriate, and `vendor/bin/pint --dirty --format agent` before committing any PHP changes.
- All new endpoints live under `/api/v1/*` and return the `BaseApiController` envelope (`{ success, message, data }`).
- **Rule A (Under-16 Students):** Self-registration via `POST /api/v1/auth/register/student` MUST reject any student whose age (from `birth_date`) is `< 16` with HTTP `422` and error code `UNDER_16_REQUIRES_PARENT`. Students `< 16` MUST be created by an authenticated Parent via `POST /api/v1/parent/students`.
- **Rule B (Agent-Only Teacher Registration):** Direct teacher registration without a valid, **active/approved** Agent referral code MUST be rejected with HTTP `422` (`AGENT_REFERRAL_REQUIRED` / `INVALID_AGENT_REFERRAL`) whenever `platform_settings.teacher_requires_agent_referral` is `true` (default `true`).
- **Rule C (Visitor Price Gate `FR-DIR-001`):** `GET /api/v1/directory/teachers` and `GET /api/v1/directory/teachers/{identifier}` MUST strip `pricing` and `price_per_session` completely from JSON responses when `$request->user() === null`.
- **Rule D (Directory Visibility):** Only teachers with `approval_status = active` AND `is_public_visible = true` appear in `GET /api/v1/directory/teachers*`.

## Review Focus

1. **Unapproved / Suspended Agent Referral Code:** A teacher submits a real `agent_code` belonging to a `pending_approval`, `rejected`, or `suspended` agent -> MUST be rejected with `422` (`INVALID_AGENT_REFERRAL`), never silently accepted or converted to direct registration.
2. **Exact 16th Birthday Boundary:** A student whose `birth_date` is exactly 16 years ago today (`now()->subYears(16)->toDateString()`) MUST be allowed to self-register; `now()->subYears(16)->addDay()->toDateString()` (15 years, 364 days) MUST be rejected with `422` (`UNDER_16_REQUIRES_PARENT`).
3. **Unauthenticated Price Leakage:** Requesting `GET /api/v1/directory/teachers` or `GET /api/v1/directory/teachers/{code}` with an expired/malformed `Bearer` token MUST treat the caller as a visitor (`price_hidden_for_visitor: true`) and omit `pricing` and `price_per_session` keys completely.
4. **Teacher Draft Save vs. Review Submission:** Saving a draft (`submit_for_review: false`) by a `pending_approval` teacher MUST persist fields without creating duplicate approval queue entries; setting `submit_for_review: true` MUST enqueue/update the approval request cleanly.
5. **Cross-Guard Identity Uniqueness on Parent-Created Child:** When a Parent creates a child student via `POST /api/v1/parent/students` with an optional email/phone already used by any guard (`agent`, `teacher`, `student`, `parent`, `admin`), `IdentityUniquenessService::assertUniqueAcrossAllGuards` MUST reject with `422`.

---

### Task 1: Sync Composer Dependencies & Verify Baseline Test Suite

**Files:**
- Verify: `composer.json`, `config/media-library.php`, `config/cors.php`

**Interfaces:**
- Produces: Working `php artisan` CLI and passing baseline `php artisan test --compact`.

- [ ] **Step 1: Install missing Composer packages (`spatie/laravel-medialibrary` etc.)**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && composer install --no-interaction'`
Expected: Exit code `0`, `vendor/spatie/laravel-medialibrary` installed.

- [ ] **Step 2: Verify Artisan route list boots cleanly**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan route:list --path=api --except-vendor'`
Expected: Exit code `0`, lists all `/api/v1/*` routes across all 7 modules without missing class errors.

- [ ] **Step 3: Run existing PHPUnit test suite to establish baseline**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan test --compact'`
Expected: All existing Phase 1 tests PASS.

---

### Task 2: Enforce Mandatory Active Agent Referral for Teacher Registration (Rule B)

**Files:**
- Modify: `Modules/Auth/app/Http/Requests/RegisterTeacherRequest.php:17-35`
- Modify: `Modules/Auth/app/Services/TeacherAuthService.php:37-119`
- Modify: `Modules/Referrals/app/Services/CodeSequenceService.php` (verify `validateReferralCode` checks `approval_status === Active` for agents)
- Modify: `Modules/Admin/app/Http/Controllers/PublicSettingsController.php` (expose `teacher_requires_agent_referral`, default `true`)
- Test: `tests/Feature/Auth/TeacherReferralGateTest.php`

**Interfaces:**
- Consumes: `CodeGeneratorContract::validateReferralCode(string $code): ?array`, `PlatformSetting` cache (`teacher_requires_agent_referral`, boolean, default `true`).
- Produces:
  - `POST /api/v1/auth/register/teacher` requires `referral_code` belonging to an `Active` Agent; returns `{ id, teacher_code, approval_status, agent_id, subjects, tokens }`.
  - `GET /api/v1/public/settings` includes `teacher_requires_agent_referral: bool`.

- [ ] **Step 1: Write failing feature tests in `tests/Feature/Auth/TeacherReferralGateTest.php`**

Test cases:
- `test_teacher_registration_fails_without_referral_code_when_gate_enabled`: POST `/api/v1/auth/register/teacher` without `referral_code` -> `422` with `error_code: "AGENT_REFERRAL_REQUIRED"`.
- `test_teacher_registration_fails_with_pending_or_suspended_agent_code`: POST with `referral_code` of `PendingApproval` agent -> `422` with `error_code: "INVALID_AGENT_REFERRAL"`.
- `test_teacher_registration_fails_with_teacher_referral_code`: POST with a Teacher's code instead of an Agent's code -> `422`.
- `test_teacher_registration_succeeds_with_active_agent_referral_code_and_returns_tokens`: POST with `Active` agent's `agent_code` -> `201`, `agent_id` matches agent, `teacher_code` prefixed with agent code, `approval_status === "pending_approval"`, `tokens.access_token` present.

- [ ] **Step 2: Run test to verify failure**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan test --compact tests/Feature/Auth/TeacherReferralGateTest.php'`
Expected: FAIL (currently allows registration without `referral_code` and does not return `tokens`).

- [ ] **Step 3: Implement Agent Referral Gate**

- In `CodeSequenceService::validateReferralCode(string $code)`: ensure Agent lookup requires `approval_status === ApprovalStatus::Active` (and `deleted_at === null`).
- In `RegisterTeacherRequest::rules()`: set `'referral_code' => [Rule::requiredIf(fn () => (bool) config('makan.teacher_requires_agent_referral', true)), 'string', 'max:40']` (reading cached platform setting `teacher_requires_agent_referral` with fallback `true`).
- In `TeacherAuthService::register()`:
  - Check `teacher_requires_agent_referral` setting; if `true` and `empty($data['referral_code'])`, throw `HttpResponseException` (`422`, `error_code: 'AGENT_REFERRAL_REQUIRED'`).
  - Validate resolved referral is `type === 'agent'` and Agent is `Active`; otherwise throw `422` (`error_code: 'INVALID_AGENT_REFERRAL'`).
  - Issue and return `'tokens' => $this->issueUserTokens($teacher)` alongside teacher summary so the newly registered teacher can immediately access `/teacher/profile` and `/teacher/dashboard` (in pending state).
- In `PublicSettingsController::index()`: include `'teacher_requires_agent_referral' => (bool) ($settings['teacher_requires_agent_referral'] ?? true)`.

- [ ] **Step 4: Run tests & Pint**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan test --compact tests/Feature/Auth/TeacherReferralGateTest.php && vendor\bin\pint --dirty --format agent'`
Expected: All 4 tests PASS, Pint clean.

- [ ] **Step 5: Commit**

```bash
git add Modules/Auth Modules/Referrals Modules/Admin tests/Feature/Auth/TeacherReferralGateTest.php
git commit -m "feat(auth): require active agent referral for teacher registration"
```

---

### Task 3: Enforce Under-16 Student Age Gate & Parent Child Creation Endpoint (Rule A)

**Files:**
- Create: `database/migrations/2026_12_15_000001_add_birth_date_to_students_table.php`
- Modify: `Modules/Auth/app/Models/Student.php:20-48`
- Modify: `Modules/Auth/app/Http/Requests/RegisterStudentRequest.php:16-30`
- Modify: `Modules/Auth/app/Services/StudentAuthService.php:32-93`
- Create: `Modules/StudentsAndParents/app/Http/Requests/CreateChildStudentRequest.php`
- Modify: `Modules/StudentsAndParents/app/Http/Controllers/ParentLinkController.php`
- Modify: `Modules/StudentsAndParents/app/Services/ParentStudentService.php`
- Modify: `Modules/StudentsAndParents/routes/api.php:15-20`
- Test: `tests/Feature/Auth/StudentAgeGateAndParentRegistrationTest.php`

**Interfaces:**
- Produces:
  - `POST /api/v1/auth/register/student` requires `birth_date` (`Y-m-d`); rejects age `< 16` with `422` (`error_code: "UNDER_16_REQUIRES_PARENT"`).
  - `POST /api/v1/parent/students` (`auth.multi:parent`): creates child `Student` (any age, designed for `< 16`), generates `student_code`, creates active `ParentStudentLink`, returns `201` with `{ student: { id, student_code, name, birth_date, grade_level, curriculum_id }, link }`.
  - `GET /api/v1/parent/students` (`auth.multi:parent`): returns list of active linked children with `student_code`, `name`, `birth_date`, `grade_level`, `curriculum`.

- [ ] **Step 1: Write failing feature tests in `tests/Feature/Auth/StudentAgeGateAndParentRegistrationTest.php`**

Test cases:
- `test_student_under_16_cannot_self_register`: `birth_date = now()->subYears(16)->addDay()->toDateString()` -> `422`, `error_code === "UNDER_16_REQUIRES_PARENT"`.
- `test_student_exactly_16_can_self_register`: `birth_date = now()->subYears(16)->toDateString()` -> `201`, student created with `birth_date` persisted.
- `test_parent_can_register_under_16_child_from_dashboard`: authenticated Parent POST `/api/v1/parent/students` with child `birth_date` (12 years old), `name`, `grade_level`, `password` -> `201`, `student_code` generated, active `parent_student_links` record created, child can log in via `POST /api/v1/auth/login/student-code`.
- `test_parent_creating_child_with_duplicate_email_fails_a03_uniqueness`: child email already used by a Teacher -> `422`.
- `test_parent_can_list_linked_children`: GET `/api/v1/parent/students` returns created child.

- [ ] **Step 2: Run test to verify failure**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan test --compact tests/Feature/Auth/StudentAgeGateAndParentRegistrationTest.php'`
Expected: FAIL (column `birth_date` missing, route `/api/v1/parent/students` missing).

- [ ] **Step 3: Add `birth_date` migration and update `Student` model**

- Migration adds `$table->date('birth_date')->nullable()->after('grade_level');`.
- Add `'birth_date'` to `Student::$fillable` and `'birth_date' => 'date'` in `Student::casts()`.

- [ ] **Step 4: Implement `< 16` check in `RegisterStudentRequest` & `StudentAuthService`**

- `RegisterStudentRequest`: add `'birth_date' => ['required', 'date', 'before:today']`.
- `StudentAuthService::register()`: compute `Carbon::parse($data['birth_date'])->age`; if `< 16`, throw `HttpResponseException` (`422`, `error_code: 'UNDER_16_REQUIRES_PARENT'`, Arabic/English clear message). Persist `'birth_date' => $data['birth_date']`.

- [ ] **Step 5: Implement `POST /api/v1/parent/students` and `GET /api/v1/parent/students`**

- `CreateChildStudentRequest`: validates `name` (`required|string|min:2|max:120`), `birth_date` (`required|date|before:today`), `grade_level` (`required|string|max:60`), `curriculum_id` (`nullable|uuid|exists:curricula,id`), `email` (`nullable|email|max:255`), `phone` (`nullable|string|min:8|max:20`), `password` (`required|string|min:8|max:120`), `referral_code` (`nullable|string|max:40`).
- `ParentStudentService::createChildStudent(ParentGuardian $parent, array $data, ?string $ip)`: runs A03 uniqueness check if email/phone supplied, validates optional teacher referral code, creates `Student` + `student_code` + active `ParentStudentLink` inside `DB::transaction`.
- `ParentStudentService::listLinkedChildren(ParentGuardian $parent): Collection`.
- Register `GET /students` and `POST /students` under `Route::prefix('parent')->middleware('auth.multi:parent')`.

- [ ] **Step 6: Run migration, tests & Pint**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan test --compact tests/Feature/Auth/StudentAgeGateAndParentRegistrationTest.php && vendor\bin\pint --dirty --format agent'`
Expected: All 5 tests PASS.

- [ ] **Step 7: Commit**

```bash
git add database/migrations Modules/Auth Modules/StudentsAndParents tests/Feature/Auth/StudentAgeGateAndParentRegistrationTest.php
git commit -m "feat(students): enforce 16+ self-registration and add parent child creation"
```

---

### Task 4: Expand Teacher Profile Schema, Media Uploads (Avatar/Cover) & Draft/Review Workflow

**Files:**
- Create: `database/migrations/2026_12_15_000002_extend_teacher_profile_fields.php`
- Modify: `Modules/Auth/app/Models/Teacher.php` (add `years_of_experience`, `stages`, `teaching_languages`, `curricula()` relation, `registerMediaCollections()` for `avatar` and `cover` singleFile)
- Modify: `Modules/Teachers/app/Http/Requests/UpdateTeacherProfileRequest.php`
- Create: `Modules/Teachers/app/Http/Requests/UploadTeacherMediaRequest.php`
- Modify: `Modules/Teachers/app/Services/TeacherProfileService.php`
- Modify: `Modules/Teachers/app/Http/Controllers/TeacherProfileController.php`
- Modify: `Modules/Teachers/routes/api.php`
- Test: `tests/Feature/Teachers/TeacherProfileManagementTest.php`

**Interfaces:**
- Produces:
  - `GET /api/v1/teacher/profile` -> full teacher profile including `approval_status`, `is_public_visible`, `years_of_experience`, `stages`, `teaching_languages`, `curricula`, `subjects`, `pricing`, `intro_video`, `avatar_url`, `cover_url`.
  - `PUT /api/v1/teacher/profile` -> accepts `name`, `specialty`, `bio`, `years_of_experience`, `stages[]`, `teaching_languages[]`, `subject_ids[]`, `curriculum_ids[]`, `video_provider`, `video_url`, `instapay_handle`, `submit_for_review` (`bool`, default `false`).
  - `POST /api/v1/teacher/profile/avatar` (`multipart/form-data`, `file`, max 5MB, `jpg,jpeg,png,webp`) -> returns `{ avatar_url }`.
  - `POST /api/v1/teacher/profile/cover` (`multipart/form-data`, `file`, max 5MB, `jpg,jpeg,png,webp`) -> returns `{ cover_url }`.

- [ ] **Step 1: Write failing feature tests in `tests/Feature/Teachers/TeacherProfileManagementTest.php`**

Test cases:
- `test_teacher_can_save_profile_draft_with_curricula_stages_and_experience`
- `test_teacher_can_submit_profile_for_review_and_enqueue_approval`
- `test_teacher_can_upload_avatar_and_cover_images` (using `Storage::fake('public')` + `UploadedFile::fake()->image(...)`)
- `test_teacher_can_manage_multi_currency_pricing_egp_and_sar`

- [ ] **Step 2: Run test to verify failure**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan test --compact tests/Feature/Teachers/TeacherProfileManagementTest.php'`
Expected: FAIL.

- [ ] **Step 3: Create migration `2026_12_15_000002_extend_teacher_profile_fields.php`**

- Add to `teachers`: `years_of_experience` (`unsignedTinyInteger`, nullable), `stages` (`json`, nullable), `teaching_languages` (`json`, nullable).
- Create pivot table `teacher_curricula` (`id` uuid PK, `teacher_id` uuid FK -> `teachers.id`, `curriculum_id` uuid FK -> `curricula.id`, `created_at`, unique `[teacher_id, curriculum_id]`).

- [ ] **Step 4: Update `Teacher`, `UpdateTeacherProfileRequest`, `TeacherProfileService`, `TeacherProfileController` & `routes/api.php`**

- Register `avatar` and `cover` `singleFile()` media collections on `Teacher`.
- Add `curricula(): BelongsToMany` on `Teacher`.
- In `TeacherProfileService::updateProfile()`: sync `curriculum_ids` when provided; only call `$this->approvals->enqueue('teacher', $teacher->id)` when `($data['submit_for_review'] ?? false) === true` and `$teacher->approval_status !== ApprovalStatus::Active`.
- Add `uploadAvatar` and `uploadCover` controller actions + routes.

- [ ] **Step 5: Run tests & Pint**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan test --compact tests/Feature/Teachers/TeacherProfileManagementTest.php && vendor\bin\pint --dirty --format agent'`
Expected: All 4 tests PASS.

- [ ] **Step 6: Commit**

```bash
git add database/migrations Modules/Auth Modules/Teachers tests/Feature/Teachers/TeacherProfileManagementTest.php
git commit -m "feat(teachers): add profile metadata, curricula pivot, media uploads, and draft/review toggle"
```

---

### Task 5: Upgrade Teachers Directory Filtering, Resource Payload & CORS / Auth Me Endpoint

**Files:**
- Modify: `Modules/Teachers/app/Http/Controllers/TeacherDirectoryController.php`
- Modify: `Modules/Teachers/app/Repositories/Eloquent/EloquentTeacherRepository.php`
- Modify: `Modules/Teachers/app/Http/Resources/TeacherDirectoryResource.php`
- Modify: `Modules/Auth/app/Http/Controllers/MultiGuardAuthController.php` & `Modules/Auth/routes/api.php` (add `GET /api/v1/auth/me`)
- Verify/Modify: `config/cors.php`
- Test: `tests/Feature/Teachers/TeacherDirectoryFiltersTest.php`

**Interfaces:**
- Produces:
  - `GET /api/v1/directory/teachers?subject=&curriculum=&stage=&language=&q=&sort=newest|experience&page=&per_page=`
  - `GET /api/v1/directory/teachers/{identifier}` (supports UUID or `teacher_code`)
  - `GET /api/v1/auth/me` (`auth.multi:agent,teacher,student,parent,admin`) -> returns `{ guard, user: { id, name, email, phone, code, approval_status, ... } }`.

- [ ] **Step 1: Write failing feature tests in `tests/Feature/Teachers/TeacherDirectoryFiltersTest.php`**

Test cases:
- `test_directory_hides_pending_or_invisible_teachers_and_shows_approved_visible_teachers`
- `test_directory_filters_by_subject_curriculum_stage_language_and_search`
- `test_directory_strips_pricing_for_visitors_and_includes_pricing_for_authenticated_users`
- `test_directory_treats_invalid_bearer_token_as_visitor_without_leaking_prices`
- `test_auth_me_returns_current_guard_and_user_profile`

- [ ] **Step 2: Run test to verify failure**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan test --compact tests/Feature/Teachers/TeacherDirectoryFiltersTest.php'`
Expected: FAIL.

- [ ] **Step 3: Implement filters, resource fields, `GET /api/v1/auth/me`, and CORS check**

- Eager-load `['subjects', 'curricula', 'pricing', 'introVideo', 'media']` in `EloquentTeacherRepository`.
- Add `curriculum`, `stage` (`whereJsonContains('stages', $stage)`), `language` (`whereJsonContains('teaching_languages', $lang)`), and `sort` (`experience` -> `orderByDesc('years_of_experience')`, default `orderByDesc('created_at')`).
- Update `TeacherDirectoryResource` to expose `avatar_url`, `cover_url`, `years_of_experience`, `stages`, `teaching_languages`, `curricula`, and (when `$request->user()?->id === $this->id`) `approval_status` + `is_public_visible`. Keep `FR-DIR-001` strict pricing strip for unauthenticated requests.
- Add `GET /api/v1/auth/me` in `MultiGuardAuthController`.
- Confirm `config/cors.php` allows `env('FRONTEND_URL', 'http://localhost:3000')`, `allowed_methods: ['*']`, `allowed_headers: ['*']`, `supports_credentials: true`.

- [ ] **Step 4: Run full test suite & Pint**

Run: `cmd /c 'cd /d "d:\Freelancing projects\Makan-Platform\Back" && php artisan test --compact && vendor\bin\pint --dirty --format agent'`
Expected: Full suite PASS, zero regressions.

- [ ] **Step 5: Commit**

```bash
git add Modules/Teachers Modules/Auth config/cors.php tests/Feature/Teachers/TeacherDirectoryFiltersTest.php
git commit -m "feat(directory): add full directory filters, media URLs, and auth/me endpoint"
```
