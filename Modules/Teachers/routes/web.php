<?php

use Illuminate\Support\Facades\Route;
use Modules\Teachers\Http\Controllers\TeachersController;

Route::resource('teachers', TeachersController::class)->only('index')->names('teachers');
