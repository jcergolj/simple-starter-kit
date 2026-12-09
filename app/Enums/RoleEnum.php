<?php

namespace App\Enums;

enum RoleEnum: string
{
    case Superadmin = 'superadmin';
    case Admin = 'admin';
    case User = 'user';

    /** @return list<self> */
    public function assignableRoles(): array
    {
        return match ($this) {
            self::Superadmin => [self::User, self::Admin, self::Superadmin],
            self::Admin => [self::User, self::Admin],
            self::User => [],
        };
    }

    public function trans(): string
    {
        return match ($this) {
            self::Superadmin => __('Superadmin'),
            self::Admin => __('Admin'),
            self::User => __('User'),
        };
    }
}
