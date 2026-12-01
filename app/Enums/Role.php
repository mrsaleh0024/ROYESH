<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Expert = 'expert';
    case GreenhouseOwner = 'greenhouse_owner';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'کارشناس ارشد',
            self::Admin => 'مدیر',
            self::Expert => 'کارشناس',
            self::GreenhouseOwner => 'گلخانه‌دار',
        };
    }
}
