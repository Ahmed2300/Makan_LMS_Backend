<?php

declare(strict_types=1);

namespace Modules\Shared\Enums;

enum GuardType: string
{
    case Agent = 'agent';
    case Teacher = 'teacher';
    case Student = 'student';
    case Parent = 'parent';
    case Admin = 'admin';

    public function table(): string
    {
        return match ($this) {
            self::Agent => 'agents',
            self::Teacher => 'teachers',
            self::Student => 'students',
            self::Parent => 'parents',
            self::Admin => 'admins',
        };
    }

    public static function userGuards(): array
    {
        return [self::Agent, self::Teacher, self::Student, self::Parent];
    }
}
