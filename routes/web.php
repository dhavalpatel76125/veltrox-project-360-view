<?php

use App\Http\Controllers\LoginController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\UploadController;
use App\Http\Middleware\EnsureActive;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware(['auth', 'auth.session', EnsureActive::class])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/new', [UploadController::class, 'create'])->name('projects.create');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->whereNumber('project')->name('projects.show');
    Route::get('/projects/{project}/replace', [UploadController::class, 'replace'])->name('projects.replace');
    Route::post('/projects/{project}/versions/{version}/live', [ProjectController::class, 'makeLive'])->scopeBindings();

    Route::post('/projects/{project}/disable', [ProjectController::class, 'disable']);
    Route::post('/projects/{project}/enable', [ProjectController::class, 'enable']);

    Route::get('/uploads/check-name', [UploadController::class, 'checkName']);
    Route::post('/uploads/inspect', [UploadController::class, 'inspect']);
    Route::post('/uploads', [UploadController::class, 'store']);
    Route::put('/uploads/{token}/files/{index}', [UploadController::class, 'chunk'])->whereNumber('index');
    Route::post('/uploads/{token}/finish', [UploadController::class, 'finish']);

    Route::get('/password', [PasswordController::class, 'edit'])->name('password');
    Route::put('/password', [PasswordController::class, 'update']);

    Route::middleware(EnsureAdmin::class)->group(function () {
        Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);
        Route::get('/team', [TeamController::class, 'index'])->name('team');
        Route::post('/team', [TeamController::class, 'store']);
        Route::patch('/team/{user}', [TeamController::class, 'update']);
    });
});
