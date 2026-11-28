<?php

use App\Http\Controllers\Api\AuthTokenController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CollaborationController;
use App\Http\Controllers\Api\DeploymentController;
use App\Http\Controllers\Api\DomainController;
use App\Http\Controllers\Api\EnvironmentVariableController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\GitController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\MeetingController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\MilestoneController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\OrganizationMemberController;
use App\Http\Controllers\Api\PreviewController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectMemberController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\SprintController;
use App\Http\Controllers\Api\TaskAttachmentController;
use App\Http\Controllers\Api\TaskCommentController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TerminalController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WorkspaceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('auth/token', [AuthTokenController::class, 'store'])->middleware('throttle:6,1');

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('user', fn (Request $request) => $request->user());
    Route::delete('auth/token', [AuthTokenController::class, 'destroy']);

    Route::get('me', [ProfileController::class, 'show']);
    Route::patch('me', [ProfileController::class, 'update']);
    Route::patch('me/settings', [ProfileController::class, 'update']);
    Route::post('me/avatar', [ProfileController::class, 'avatar']);
    Route::put('me/password', [ProfileController::class, 'password']);
    Route::post('me/organizations/{organization}/activate', [ProfileController::class, 'activateOrganization']);

    Route::get('search', SearchController::class);
    Route::get('users', [UserController::class, 'index']);

    Route::get('invitations', [InvitationController::class, 'index']);
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept']);
    Route::delete('invitations/{token}', [InvitationController::class, 'destroy']);

    Route::get('organizations', [OrganizationController::class, 'index']);
    Route::post('organizations', [OrganizationController::class, 'store']);
    Route::get('organizations/{organization}', [OrganizationController::class, 'show']);
    Route::patch('organizations/{organization}', [OrganizationController::class, 'update']);
    Route::delete('organizations/{organization}', [OrganizationController::class, 'destroy']);
    Route::get('organizations/{organization}/members', [OrganizationMemberController::class, 'index']);
    Route::post('organizations/{organization}/members', [OrganizationMemberController::class, 'store']);
    Route::patch('organizations/{organization}/members/{user}', [OrganizationMemberController::class, 'update']);
    Route::delete('organizations/{organization}/members/{user}', [OrganizationMemberController::class, 'destroy']);
    Route::post('organizations/{organization}/channels', [ChatController::class, 'createChannel']);

    Route::get('projects', [ProjectController::class, 'index']);
    Route::post('projects', [ProjectController::class, 'store']);
    Route::get('projects/{project}', [ProjectController::class, 'show']);
    Route::patch('projects/{project}', [ProjectController::class, 'update']);
    Route::delete('projects/{project}', [ProjectController::class, 'destroy']);
    Route::get('projects/{project}/members', [ProjectMemberController::class, 'index']);
    Route::post('projects/{project}/members', [ProjectMemberController::class, 'store']);
    Route::patch('projects/{project}/members/{user}', [ProjectMemberController::class, 'update']);
    Route::delete('projects/{project}/members/{user}', [ProjectMemberController::class, 'destroy']);

    Route::get('projects/{project}/workspace', [WorkspaceController::class, 'show']);
    Route::post('projects/{project}/workspace/provision', [WorkspaceController::class, 'provision']);
    Route::post('projects/{project}/workspace/start', [WorkspaceController::class, 'start']);
    Route::post('projects/{project}/workspace/stop', [WorkspaceController::class, 'stop']);
    Route::get('projects/{project}/workspace/resources', [WorkspaceController::class, 'resources']);
    Route::get('projects/{project}/workspace/processes', [WorkspaceController::class, 'processes']);
    Route::post('projects/{project}/workspace/processes/{pid}/kill', [WorkspaceController::class, 'killProcess']);
    Route::post('projects/{project}/preview/start', [PreviewController::class, 'start']);
    Route::post('projects/{project}/preview/stop', [PreviewController::class, 'stop']);

    Route::get('projects/{project}/terminals', [TerminalController::class, 'index']);
    Route::post('projects/{project}/workspace/terminal', [TerminalController::class, 'store']);
    Route::delete('terminals/{terminal}', [TerminalController::class, 'destroy']);
    Route::post('terminals/{terminal}/token', [TerminalController::class, 'token']);
    Route::post('terminals/{terminal}/heartbeat', [TerminalController::class, 'heartbeat']);

    Route::get('projects/{project}/files', [FileController::class, 'index']);
    Route::post('projects/{project}/files', [FileController::class, 'store']);
    Route::get('files/{file}', [FileController::class, 'show']);
    Route::put('files/{file}', [FileController::class, 'update']);
    Route::patch('files/{file}', [FileController::class, 'rename']);
    Route::delete('files/{file}', [FileController::class, 'destroy']);
    Route::get('files/{file}/versions', [FileController::class, 'versions']);
    Route::get('files/{file}/versions/{version}', [FileController::class, 'version']);
    Route::post('files/{file}/collab-token', [CollaborationController::class, 'store']);

    Route::get('projects/{project}/env', [EnvironmentVariableController::class, 'index']);
    Route::post('projects/{project}/env', [EnvironmentVariableController::class, 'upsert']);
    Route::delete('env/{variable}', [EnvironmentVariableController::class, 'destroy']);

    Route::get('projects/{project}/tasks', [TaskController::class, 'index']);
    Route::post('projects/{project}/tasks', [TaskController::class, 'store']);
    Route::get('tasks/{task}', [TaskController::class, 'show']);
    Route::patch('tasks/{task}', [TaskController::class, 'update']);
    Route::delete('tasks/{task}', [TaskController::class, 'destroy']);
    Route::patch('tasks/{task}/move', [TaskController::class, 'move']);
    Route::post('tasks/{task}/comments', [TaskCommentController::class, 'store']);
    Route::patch('comments/{comment}', [TaskCommentController::class, 'update']);
    Route::delete('comments/{comment}', [TaskCommentController::class, 'destroy']);
    Route::post('tasks/{task}/attachments', [TaskAttachmentController::class, 'store']);
    Route::delete('attachments/{attachment}', [TaskAttachmentController::class, 'destroy']);
    Route::get('projects/{project}/sprints', [SprintController::class, 'index']);
    Route::post('projects/{project}/sprints', [SprintController::class, 'store']);
    Route::patch('projects/{project}/sprints/{sprint}', [SprintController::class, 'update']);
    Route::delete('projects/{project}/sprints/{sprint}', [SprintController::class, 'destroy']);
    Route::get('projects/{project}/milestones', [MilestoneController::class, 'index']);
    Route::post('projects/{project}/milestones', [MilestoneController::class, 'store']);
    Route::patch('projects/{project}/milestones/{milestone}', [MilestoneController::class, 'update']);
    Route::delete('projects/{project}/milestones/{milestone}', [MilestoneController::class, 'destroy']);

    Route::get('chats', [ChatController::class, 'index']);
    Route::post('chats/direct', [ChatController::class, 'direct']);
    Route::get('chats/{chat}/messages', [ChatController::class, 'messages']);
    Route::post('chats/{chat}/messages', [ChatController::class, 'send']);
    Route::post('chats/{chat}/read', [ChatController::class, 'read']);
    Route::post('chats/{chat}/typing', [ChatController::class, 'typing']);
    Route::get('chats/{chat}/search', [ChatController::class, 'search']);
    Route::patch('messages/{message}', [MessageController::class, 'update']);
    Route::delete('messages/{message}', [MessageController::class, 'destroy']);
    Route::post('messages/{message}/reactions', [MessageController::class, 'react']);

    Route::get('meetings', [MeetingController::class, 'index']);
    Route::post('meetings', [MeetingController::class, 'store']);
    Route::get('meetings/{meeting}', [MeetingController::class, 'show']);
    Route::post('meetings/{meeting}/join', [MeetingController::class, 'join']);
    Route::post('meetings/{meeting}/leave', [MeetingController::class, 'leave']);
    Route::post('meetings/{meeting}/end', [MeetingController::class, 'end']);
    Route::post('meetings/{meeting}/signal', [MeetingController::class, 'signal']);

    Route::get('projects/{project}/git', [GitController::class, 'status']);
    Route::post('projects/{project}/git', [GitController::class, 'connect']);
    Route::post('projects/{project}/git/clone', [GitController::class, 'clone']);
    Route::get('projects/{project}/git/status', [GitController::class, 'status']);
    Route::get('projects/{project}/git/branches', [GitController::class, 'branches']);
    Route::post('projects/{project}/git/branches', [GitController::class, 'createBranch']);
    Route::post('projects/{project}/git/checkout', [GitController::class, 'checkout']);
    Route::post('projects/{project}/git/commit', [GitController::class, 'commit']);
    Route::post('projects/{project}/git/push', [GitController::class, 'push']);
    Route::post('projects/{project}/git/pull', [GitController::class, 'pull']);
    Route::get('projects/{project}/git/log', [GitController::class, 'log']);
    Route::get('projects/{project}/git/diff', [GitController::class, 'diff']);
    Route::get('projects/{project}/git/pull-requests', [GitController::class, 'pullRequests']);
    Route::post('projects/{project}/git/pull-requests', [GitController::class, 'createPullRequest']);
    Route::post('projects/{project}/git/pull-requests/{pullRequest}/merge', [GitController::class, 'mergePullRequest']);

    Route::get('projects/{project}/deployments', [DeploymentController::class, 'index']);
    Route::post('projects/{project}/deployments', [DeploymentController::class, 'store']);
    Route::get('deployments/{deployment}', [DeploymentController::class, 'show']);
    Route::get('deployments/{deployment}/logs', [DeploymentController::class, 'logs']);
    Route::post('deployments/{deployment}/rollback', [DeploymentController::class, 'rollback']);
    Route::get('projects/{project}/domains', [DomainController::class, 'index']);
    Route::post('projects/{project}/domains', [DomainController::class, 'store']);
    Route::post('projects/{project}/domains/{domain}/verify', [DomainController::class, 'verify']);
    Route::delete('projects/{project}/domains/{domain}', [DomainController::class, 'destroy']);

    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read']);
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy']);
});
