<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Modules\Admin\Models\PlatformSetting;
use Modules\Auth\Models\Admin;
use Modules\StudentsAndParents\Models\Curriculum;
use Modules\Teachers\Models\Subject;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $adminPermissions = [
            'admin.dashboard.view',
            'admin.audit_logs.view',
            'admin.users.view',
            'admin.users.suspend',
            'admin.users.activate',
            'admin.users.delete',
            'admin.users.reset_password',
            'admin.approvals.view',
            'admin.approvals.manage',
            'admin.teachers.visibility',
            'admin.catalog.manage',
            'admin.parent_links.manage',
            'admin.sequences.view',
            'admin.settings.view',
            'admin.settings.update',
            'admin.roles.manage',
        ];

        foreach ($adminPermissions as $perm) {
            Permission::query()->firstOrCreate(['name' => $perm, 'guard_name' => 'admin']);
        }

        $superAdminRole = Role::query()->firstOrCreate(['name' => 'super_admin', 'guard_name' => 'admin']);
        $superAdminRole->syncPermissions($adminPermissions);

        $opsManagerRole = Role::query()->firstOrCreate(['name' => 'operations_manager', 'guard_name' => 'admin']);
        $opsManagerRole->syncPermissions([
            'admin.dashboard.view',
            'admin.users.view',
            'admin.users.suspend',
            'admin.users.activate',
            'admin.users.reset_password',
            'admin.approvals.view',
            'admin.approvals.manage',
            'admin.teachers.visibility',
            'admin.catalog.manage',
            'admin.parent_links.manage',
        ]);

        $supportRole = Role::query()->firstOrCreate(['name' => 'support_agent', 'guard_name' => 'admin']);
        $supportRole->syncPermissions([
            'admin.dashboard.view',
            'admin.users.view',
            'admin.approvals.view',
        ]);

        $admin = Admin::query()->firstOrCreate(
            ['email_normalized' => 'admin@makanedu.com'],
            [
                'name' => 'Makan Super Admin',
                'phone_e164' => '+201000000001',
                'password_hash' => Hash::make('Admin@2026!'),
                'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
                'rbac_role' => 'super_admin',
                'is_active' => true,
                'account_settings' => ['notifications' => ['security_alerts' => true]],
            ]
        );
        $admin->assignRole($superAdminRole);

        $subjects = [
            ['slug' => 'math', 'name_ar' => 'الرياضيات', 'name_en' => 'Mathematics'],
            ['slug' => 'arabic', 'name_ar' => 'اللغة العربية', 'name_en' => 'Arabic Language'],
            ['slug' => 'english', 'name_ar' => 'اللغة الإنجليزية', 'name_en' => 'English Language'],
            ['slug' => 'physics', 'name_ar' => 'الفيزياء', 'name_en' => 'Physics'],
            ['slug' => 'chemistry', 'name_ar' => 'الكيمياء', 'name_en' => 'Chemistry'],
            ['slug' => 'foundation', 'name_ar' => 'تأسيس متعدد المواد', 'name_en' => 'Foundation Multi-Subject'],
        ];

        foreach ($subjects as $subject) {
            Subject::query()->firstOrCreate(
                ['slug' => $subject['slug']],
                ['name_ar' => $subject['name_ar'], 'name_en' => $subject['name_en'], 'is_active' => true]
            );
        }

        $curricula = [
            ['slug' => 'egypt-national', 'name_ar' => 'المنهج المصري', 'name_en' => 'Egyptian National'],
            ['slug' => 'igcse', 'name_ar' => 'IGCSE البريطاني', 'name_en' => 'IGCSE'],
            ['slug' => 'american', 'name_ar' => 'الدبلومة الأمريكية', 'name_en' => 'American Diploma'],
            ['slug' => 'saudi', 'name_ar' => 'المنهج السعودي', 'name_en' => 'Saudi National'],
        ];

        foreach ($curricula as $curriculum) {
            Curriculum::query()->firstOrCreate(
                ['slug' => $curriculum['slug']],
                ['name_ar' => $curriculum['name_ar'], 'name_en' => $curriculum['name_en'], 'is_active' => true]
            );
        }

        $settings = [
            [
                'key' => 'commissions.rules',
                'category' => 'commissions',
                'value_json' => [
                    'direct_rate_pct' => 15,
                    'first_transfer_teacher_pct' => 5,
                    'first_transfer_platform_pct' => 15,
                    'agent_split_pct' => 5,
                    'store_commission_pct' => 10,
                ],
                'description' => 'Default platform & referral commission rates (OQ-01, OQ-02)',
                'is_public' => false,
            ],
            [
                'key' => 'cancellation.policy',
                'category' => 'cancellation',
                'value_json' => [
                    'free_refund_hours' => 24,
                    'same_day_deduction_pct' => 25,
                ],
                'description' => 'Cancellation refund rules (OQ-03)',
                'is_public' => true,
            ],
            [
                'key' => 'packages_and_ranking.defaults',
                'category' => 'packages_and_ranking',
                'value_json' => [
                    'session_package_sizes' => [4, 8],
                    'top_performer_weights' => ['rating' => 50, 'commitment' => 30, 'continuity' => 20],
                ],
                'description' => 'Session packages and ranking weights (OQ-04, OQ-05)',
                'is_public' => true,
            ],
            [
                'key' => 'auth_and_security.defaults',
                'category' => 'auth_and_security',
                'value_json' => [
                    'student_lockout_attempts' => 5,
                    'student_lockout_minutes' => 15,
                    'admin_idle_timeout_minutes' => 30,
                    'password_min_length' => 8,
                    'captcha_provider' => 'turnstile',
                ],
                'description' => 'Authentication & brute-force thresholds (FR-SEC-001)',
                'is_public' => false,
            ],
            [
                'key' => 'media_and_branding.defaults',
                'category' => 'media_and_branding',
                'value_json' => [
                    'allowed_video_providers' => ['youtube', 'vimeo'],
                    'theme_palette' => 'teal_gold',
                    'maintenance_mode' => false,
                ],
                'description' => 'Media providers and design tokens (OQ-12, OQ-15)',
                'is_public' => true,
            ],
            [
                'key' => 'ops_and_legal.defaults',
                'category' => 'ops_and_legal',
                'value_json' => [
                    'instapay_number' => '01111134174',
                    'support_whatsapp' => '01094369445',
                    'require_parent_under_16' => false,
                    'cookies_banner_enabled' => true,
                ],
                'description' => 'Operational accounts & Law 151/2020 settings (OQ-09, OQ-14)',
                'is_public' => true,
            ],
            [
                'key' => 'teacher_requires_agent_referral',
                'category' => 'auth_and_security',
                'value_json' => false,
                'description' => 'Whether teacher registration requires an active agent referral code.',
                'is_public' => true,
            ],
        ];

        foreach ($settings as $item) {
            PlatformSetting::query()->updateOrCreate(
                ['key' => $item['key']],
                array_merge($item, ['updated_by' => $admin->id, 'updated_at' => now()])
            );
        }

        Cache::forget('platform_settings:public');
    }
}
