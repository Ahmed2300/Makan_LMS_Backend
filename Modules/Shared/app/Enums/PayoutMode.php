<?php

declare(strict_types=1);

namespace Modules\Shared\Enums;

enum PayoutMode: string
{
    case DirectToTeachers = 'DIRECT_TO_TEACHERS';
    case ViaAgent = 'VIA_AGENT';
}
