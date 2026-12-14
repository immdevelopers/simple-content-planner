<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\BrandWorkspaceController;
use App\Http\Controllers\ContentPlanController;
use App\Http\Controllers\ContentPlanPreviewController;
use App\Http\Controllers\ContentPlanStatusController;
use App\Http\Controllers\DriveChunkController;
use App\Http\Controllers\DriveController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.update');
});

Route::middleware(['auth', 'active.user'])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::redirect('/', '/brands');
    Route::post('/settings/accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::put('/settings/accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::patch('/settings/brands/{brand}/uploader', [TeamController::class, 'defaultUploader'])->name('team.default-uploader');
    Route::get('/team/notices', [TeamController::class, 'notices'])->name('team.notices');
    Route::get('/team/notices/history', [TeamController::class, 'noticeHistory'])->name('team.notices.history');
    Route::post('/team/notices/{notice}/open', [TeamController::class, 'openNotice'])->whereNumber('notice')->name('team.notices.open');
    Route::get('/team/content/{contentPlan}', [TeamController::class, 'show'])->withTrashed()->name('team.show');
    Route::post('/team/content/{contentPlan}/{action}', [TeamController::class, 'change'])
        ->whereIn('action', ['assign', 'send', 'start', 'brief_revision', 'produced', 'package', 'handoff', 'asset_revision', 'publish', 'correct_publication', 'schedule'])
        ->name('team.change');

    Route::post('/drive/brands/{brand}/folders', [DriveController::class, 'storeFolder'])->name('drive.folders.store');
    Route::get('/drive/brands/{brand}/planner-options', [DriveController::class, 'plannerOptions'])->name('drive.planner-options');
    Route::put('/drive/folders/{driveFolder}', [DriveController::class, 'updateFolder'])->name('drive.folders.update');
    Route::delete('/drive/folders/{driveFolder}', [DriveController::class, 'destroyFolder'])->name('drive.folders.destroy');
    Route::post('/drive/brands/{brand}/packages', [DriveController::class, 'storePackage'])->name('drive.packages.store');
    Route::put('/drive/packages/{drivePackage}', [DriveController::class, 'updatePackage'])->name('drive.packages.update');
    Route::delete('/drive/packages/{drivePackage}', [DriveController::class, 'destroyPackage'])->name('drive.packages.destroy');
    Route::patch('/drive/packages/{drivePackage}/state', [DriveController::class, 'state'])->name('drive.packages.state');
    Route::post('/drive/packages/{drivePackage}/files', [DriveController::class, 'upload'])->name('drive.files.store');
    Route::post('/drive/packages/{drivePackage}/files/chunks/{uploadId}', DriveChunkController::class)->whereUuid('uploadId')->name('drive.files.chunks');
    Route::delete('/drive/packages/{drivePackage}/files/chunks/{uploadId}', [DriveChunkController::class, 'destroy'])->whereUuid('uploadId')->name('drive.files.chunks.destroy');
    Route::patch('/drive/packages/{drivePackage}/files/order', [DriveController::class, 'order'])->name('drive.files.order');
    Route::delete('/drive/files/{driveFile}', [DriveController::class, 'destroyFile'])->name('drive.files.destroy');
    Route::get('/drive/files/{driveFile}/preview', [DriveController::class, 'preview'])->name('drive.files.preview');
    Route::get('/drive/files/{driveFile}/download', [DriveController::class, 'download'])->name('drive.files.download');
    Route::get('/drive/packages/{drivePackage}/download', [DriveController::class, 'bundle'])->name('drive.packages.bundle');

    Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
    Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
    Route::put('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
    Route::delete('/brands/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');
    Route::get('/brands/{brand}/workspace', [BrandWorkspaceController::class, 'show'])->name('brands.workspace');
    Route::get('/brands/{brand}/archive', [ContentPlanController::class, 'archive'])->name('contents.archive');

    Route::post('/brands/{brand}/contents', [ContentPlanController::class, 'store'])->name('contents.store');
    Route::put('/contents/{contentPlan}', [ContentPlanController::class, 'update'])->name('contents.update');
    Route::delete('/contents/{contentPlan}', [ContentPlanController::class, 'destroy'])->name('contents.destroy');
    Route::patch('/contents/{contentPlan}/restore', [ContentPlanController::class, 'restore'])->withTrashed()->name('contents.restore');
    Route::patch('/contents/{contentPlan}/toggle-made', ContentPlanStatusController::class)->name('contents.toggle-made');
    Route::get('/contents/{contentPlan}/preview', [ContentPlanPreviewController::class, 'show'])->withTrashed()->name('contents.preview');
    Route::get('/contents/{contentPlan}/detail', [ContentPlanPreviewController::class, 'detail'])->name('contents.detail');
    Route::get('/contents/{contentPlan}/pdf', [ContentPlanPreviewController::class, 'previewPdf'])->withTrashed()->name('contents.pdf.preview');
    Route::get('/contents/{contentPlan}/pdf/download', [ContentPlanPreviewController::class, 'downloadPdf'])->withTrashed()->name('contents.pdf.download');
    Route::get('/contents/{contentPlan}/print', [ContentPlanPreviewController::class, 'print'])->withTrashed()->name('contents.print');

    Route::get('/media/brands/{brand}/logo', [MediaController::class, 'brandLogo'])->name('media.brand-logo');
    Route::get('/media/{contentImage}', [MediaController::class, 'show'])->name('media.show');
});
