<?php

use Illuminate\Support\Facades\Route;
use Modules\StudentsAndParents\Http\Controllers\StudentsAndParentsController;

Route::resource('studentsandparents', StudentsAndParentsController::class)->only('index')->names('studentsandparents');
