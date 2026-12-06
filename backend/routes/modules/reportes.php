<?php

use App\Presentation\Http\Controllers\Api\ReporteController;
use Illuminate\Support\Facades\Route;

Route::get('/fichas/{filename}', [ReporteController::class, 'ficha'])->where('filename', '[A-Za-z0-9._-]{1,255}');
