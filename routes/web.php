<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class);
Route::middleware('merchant')->get('/merchants/{merchant}/dashboard', [DashboardController::class, 'show']);
