<?php

// Modules/Teachers/Enums/DocumentStatus.php

namespace Modules\Teachers\Enums;

enum DocumentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
