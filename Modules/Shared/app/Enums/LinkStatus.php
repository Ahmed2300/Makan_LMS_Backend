<?php

declare(strict_types=1);

namespace Modules\Shared\Enums;

enum LinkStatus: string
{
    case Active = 'ACTIVE';
    case Revoked = 'REVOKED';
}
