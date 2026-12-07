<?php

namespace App\Enums;

enum AttendanceType: string
{
    case Hadir = 'HADIR';
    case OnSite = 'ON-SITE';
    case Sakit = 'SAKIT';

    public function label(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::OnSite => 'On-Site',
            self::Sakit => 'Sakit',
        };
    }
}
