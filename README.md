# Makan Educational Platform — Backend API (Phase 1 MVP)

API-only **Laravel 13 Modular Monolith** for the **Makan Educational Platform (`makanedu.com`)**, implementing Phase 1 (MVP) from `BRD_Main_v1.2.pdf` and `BRD_Appendix_v1.2.pdf`.

---

## Tech Stack

* **Framework:** Laravel 13 (`laravel/framework ^13.17`, PHP `^8.3`)
* **Architecture:** Modular Monolith via [`nwidart/laravel-modules`](https://github.com/nWidart/laravel-modules) (`^13.0`) + `wikimedia/composer-merge-plugin`
* **Authentication:** Laravel Sanctum (`^4.0`) with **5 standalone Multi-Guard tables** (`agent`, `teacher`, `student`, `parent`, `admin`)
* **RBAC & Media:** `spatie/laravel-permission` (`^8.6`, UUID morphs) & `spatie/laravel-medialibrary` (`^11.23`, UUID morphs)
* **Realtime:** Laravel Reverb (`^1.15`)
* **Database:** PostgreSQL 16 (production/staging) · Isolated SQLite `:memory:` (automated testing)

---

## Module Structure (`Modules/`)

```text
Modules/
├── Shared/              # Enums, Inter-Module Contracts, Events, Middleware, ApiResponseTrait, LegalController
├── Auth/                # 5 Guard Models (Agent, Teacher, Student, ParentGuardian, Admin), Isolated Auth Services, A-03 Guard
├── Referrals/           # Atomic SELECT ... FOR UPDATE code_sequences engine (+AG-0001, +MK-T001, +STD-0001, +PAR-0001)
├── Teachers/            # Public Directory (visitor price stripping), M:N teacher_subjects, teacher_pricing, media_assets
├── StudentsAndParents/  # parent_student_links, curricula, child password reset, per-role account_settings (JSONB)
├── Admin/               # /ops-portal (2FA+RBAC): Dashboard, User Lifecycle, Approvals, Catalog, Settings, Roles, Audit Logs
└── Notifications/       # Event Listeners & 5 Arabic RTL Mailables (EML-01 .. EML-05)
```

---

## Setup & Local Development

```bash
cd backend

# 1. Install PHP dependencies
composer install

# 2. Configure environment
cp .env.example .env
php artisan key:generate

# 3. Run migrations & seeders (subjects, curricula, platform_settings, admin roles & super_admin)
php artisan migrate --seed

# 4. Start API & Reverb WebSocket servers
php artisan serve
php artisan reverb:start
```

### Default Seeded Super Admin (Development / Staging)
* **Email:** `admin@makanedu.com`
* **Password:** `Admin@2026!`
* **TOTP Secret:** `JBSWY3DPEHPK3PXP` (verify via `POST /api/v1/auth/admin/2fa/verify`)

---

## Phase 1 API Endpoints (`/api/v1`)

| Group | Endpoints | Notes |
| :--- | :--- | :--- |
| **Auth** | `POST /auth/register/{agent,teacher,student,parent}`<br>`POST /auth/login`, `POST /auth/login/student-code`<br>`POST /auth/admin/login`, `POST /auth/admin/2fa/verify`<br>`POST /auth/refresh`, `POST /auth/logout` | Turnstile CAPTCHA, `A-03` cross-guard uniqueness (`409`), 5-attempt / 15-min lockout (`423`), 30-min admin idle lock |
| **Directory & Teacher** | `GET /directory/teachers`, `GET /directory/teachers/{id}`<br>`GET /lookups/subjects`, `GET /lookups/curricula`<br>`GET/PUT /teacher/profile`, `POST/DELETE /teacher/pricing` | Prices stripped server-side for unauthenticated visitors; M:N `teacher_subjects` |
| **Parent & Account** | `POST /parent/link-student`<br>`POST /parent/students/{id}/reset-password`<br>`GET /me/dashboard`, `PUT /me/account-settings` | Revokes student tokens & sets `must_change_password = true`; per-guard `account_settings` JSONB |
| **Referrals** | `GET /referrals/validate/{code}`, `GET /me/referral-info` | Atomic `code_sequences` expanding past `9999` |
| **Admin (`/admin/*`)** | `GET /admin/dashboard/stats`, `GET /admin/audit-logs`<br>`GET /admin/users`, `PATCH .../suspend`, `.../activate`, `DELETE ...`<br>`GET /admin/approvals`, `PATCH /admin/{agents,teachers}/{id}/approve\|reject`<br>`CRUD /admin/subjects`, `CRUD /admin/curricula`<br>`GET/PUT /admin/settings`, `GET/POST /admin/roles`, `GET /admin/permissions` | Protected by `auth.multi:admin`, `admin.2fa`, and `admin.rbac` |
| **Public & Legal** | `GET /public/settings`, `GET /legal/{terms,privacy}` | Egyptian Data Protection Law `151/2020` compliance |

---

## Testing & Code Style

Testing is **completely isolated** from development and production databases via [phpunit.xml](phpunit.xml) (`force="true"`) and [.env.testing](.env.testing) (`sqlite` `:memory:`):

```bash
# Run all Unit & Feature tests
php artisan test

# Check / fix code formatting (Laravel Pint)
./vendor/bin/pint --test Modules/ tests/
```
