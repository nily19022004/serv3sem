<?php

use App\Http\Controllers\API\ArticleController;
use App\Http\Controllers\API\AuthController;
use Illuminate\Support\Facades\Route;

// Auth
Route::post('/auth/signUp', [AuthController::class, 'signUp']);
Route::post('/auth/signIn', [AuthController::class, 'customlogin']);
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

// Статьи (посредник log.view из прошлого задания остаётся)
Route::apiResource('article', ArticleController::class)
    ->middleware(['auth:sanctum', 'log.view']);

Route::get('/notification/{notification}', [ArticleController::class, 'readNotification'])
    ->name('notification.read')
    ->middleware('auth:sanctum');