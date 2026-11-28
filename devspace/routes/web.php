<?php

use App\Http\Controllers\Web\ChatPageController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\InvitationPageController;
use App\Http\Controllers\Web\MeetingPageController;
use App\Http\Controllers\Web\NotificationPageController;
use App\Http\Controllers\Web\OrganizationPageController;
use App\Http\Controllers\Web\PreviewProxyController;
use App\Http\Controllers\Web\ProjectPageController;
use App\Http\Controllers\Web\TaskPageController;
use Illuminate\Support\Facades\Route;
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('projects', [ProjectPageController::class, 'index'])->name('projects.index');
    Route::get('projects/{project}', [ProjectPageController::class, 'show'])->name('projects.show');
    Route::get('projects/{project}/workspace', [ProjectPageController::class, 'workspace'])->name('projects.workspace');
    Route::get('projects/{project}/tasks', [TaskPageController::class, 'index'])->name('tasks.index');
    Route::get('tasks', [TaskPageController::class, 'overview'])->name('tasks.overview');

    Route::get('organizations', [OrganizationPageController::class, 'index'])->name('organizations.index');
    Route::get('organizations/{organization}', [OrganizationPageController::class, 'show'])->name('organizations.show');
    Route::get('invitations/{token}', InvitationPageController::class)->name('invitations.accept');

    Route::get('messages', [ChatPageController::class, 'index'])->name('messages.index');
    Route::get('meetings', [MeetingPageController::class, 'index'])->name('meetings.index');
    Route::get('meetings/{meeting}', [MeetingPageController::class, 'show'])->name('meetings.show');
    Route::get('notifications', [NotificationPageController::class, 'index'])->name('notifications.index');
});

Route::get('preview/{project}/{path?}', PreviewProxyController::class)
    ->where('path', '.*')
    ->middleware(['auth', 'verified'])
    ->name('preview.proxy');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
