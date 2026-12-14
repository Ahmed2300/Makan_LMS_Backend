<?php

declare(strict_types=1);

namespace Modules\Shared\Enums;

enum MediaProvider: string
{
    case YouTube = 'youtube';
    case Vimeo = 'vimeo';
    case S3 = 's3';
}
