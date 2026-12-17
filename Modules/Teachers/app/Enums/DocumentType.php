<?php

namespace Modules\Teachers\Enums;

enum DocumentType: string
{
    case NationalIdFront = 'national_id_front';
    case NationalIdBack = 'national_id_back';
    case Certificate = 'certificate';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::NationalIdFront => 'بطاقة الرقم القومي (أمام)',
            self::NationalIdBack => 'بطاقة الرقم القومي (خلف)',
            self::Certificate => 'شهادة علمية',
            self::Other => 'مستند آخر',
        };
    }
}
