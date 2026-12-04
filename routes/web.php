<?php

use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\ClubScheduleController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::get('/schedule', [ClubScheduleController::class, 'index'])->name('club.schedule');
Route::get('/schedule/data', [ClubScheduleController::class, 'data'])->name('club.schedule.data');

Route::post('/telegram/webhook', TelegramWebhookController::class)
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('telegram.webhook');
