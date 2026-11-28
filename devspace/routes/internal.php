<?php

use App\Http\Controllers\Internal\CollaborationController;
use App\Http\Controllers\Internal\TerminalController;
use App\Http\Controllers\Internal\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('collab/files/{file}', [CollaborationController::class, 'show']);
Route::post('collab/files/{file}', [CollaborationController::class, 'update']);
Route::get('workspaces/{workspace}', [WorkspaceController::class, 'runtime']);
Route::post('workspaces/{workspace}/heartbeat', [WorkspaceController::class, 'heartbeat']);
Route::post('terminal/audit', [TerminalController::class, 'audit']);
