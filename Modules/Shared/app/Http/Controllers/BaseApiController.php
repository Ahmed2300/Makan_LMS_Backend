<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controller;
use Modules\Shared\Http\Concerns\ApiResponseTrait;

abstract class BaseApiController extends Controller
{
    use ApiResponseTrait;
    use AuthorizesRequests;
}
