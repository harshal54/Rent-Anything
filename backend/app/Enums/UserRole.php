<?php

namespace App\Enums;

enum UserRole: string
{
    case ADMIN = 'admin';
    case OWNER = 'owner';
    case BUYER = 'buyer';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Admin',
            self::OWNER => 'Owner',
            self::BUYER => 'Buyer',
        };
    }

    public function dashboardRoute(): string
    {
        return match ($this) {
            self::ADMIN => 'admin.dashboard',
            self::OWNER => 'owner.dashboard',
            self::BUYER => 'buyer.dashboard',
        };
    }
}
