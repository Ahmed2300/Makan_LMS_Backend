<?php

use Illuminate\Support\Facades\Route;
use Modules\Shared\Http\Controllers\LegalController;

Route::prefix('v1')->group(function (): void {
    Route::get('/legal/{page}', [LegalController::class, 'show'])
        ->whereIn('page', ['terms', 'privacy']);
});
