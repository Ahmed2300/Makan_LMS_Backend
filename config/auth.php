<?php

use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;

return [
    'defaults' => [
        'guard' => env('AUTH_GUARD', 'student'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'students'),
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'students',
        ],
        'agent' => [
            'driver' => 'session',
            'provider' => 'agents',
        ],
        'teacher' => [
            'driver' => 'session',
            'provider' => 'teachers',
        ],
        'student' => [
            'driver' => 'session',
            'provider' => 'students',
        ],
        'parent' => [
            'driver' => 'session',
            'provider' => 'parents',
        ],
        'admin' => [
            'driver' => 'session',
            'provider' => 'admins',
        ],
    ],

    'providers' => [
        'agents' => [
            'driver' => 'eloquent',
            'model' => Agent::class,
        ],
        'teachers' => [
            'driver' => 'eloquent',
            'model' => Teacher::class,
        ],
        'students' => [
            'driver' => 'eloquent',
            'model' => Student::class,
        ],
        'parents' => [
            'driver' => 'eloquent',
            'model' => ParentGuardian::class,
        ],
        'admins' => [
            'driver' => 'eloquent',
            'model' => Admin::class,
        ],
    ],

    'passwords' => [
        'students' => [
            'provider' => 'students',
            'table' => 'password_reset_tokens',
            'expire' => 30,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),
];
