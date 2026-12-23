<?php

use App\Http\Controllers\Admin\ActionPlanController as AdminActionPlanController;
use App\Http\Controllers\Admin\AuditCategoryController as AdminAuditCategoryController;
use App\Http\Controllers\Admin\AuditController as AdminAuditController;
use App\Http\Controllers\Admin\AuditMasterController as AdminAuditMasterController;
use App\Http\Controllers\Admin\ChecklistMasterController as AdminChecklistMasterController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FindingController as AdminFindingController;
use App\Http\Controllers\Admin\NotificationRuleController as AdminNotificationRuleController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SopController as AdminSopController;
use App\Http\Controllers\Admin\StoreController as AdminStoreController;
use App\Http\Controllers\Admin\SystemSettingController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auditor\AuditController as AuditorAuditController;
use App\Http\Controllers\Auditor\AuditDocumentController as AuditorAuditDocumentController;
use App\Http\Controllers\Auditor\DashboardController as AuditorDashboardController;
use App\Http\Controllers\Auditor\EvidenceVerificationController;
use App\Http\Controllers\Auditor\FindingController as AuditorFindingController;
use App\Http\Controllers\Auditor\QualityFindingController as AuditorQualityFindingController;
use App\Http\Controllers\Auditor\ReportController as AuditorReportController;
use App\Http\Controllers\Coordinator\ActionPlanController as CoordinatorActionPlanController;
use App\Http\Controllers\Coordinator\AuditController as CoordinatorAuditController;
use App\Http\Controllers\Coordinator\DashboardController as CoordinatorDashboardController;
use App\Http\Controllers\Coordinator\FindingController as CoordinatorFindingController;
use App\Http\Controllers\Coordinator\ReportController as CoordinatorReportController;
use App\Http\Controllers\Coordinator\StoreController as CoordinatorStoreController;
use App\Http\Controllers\AuditChecklistController;
use App\Http\Controllers\AuditClosureRequestController;
use App\Http\Controllers\BapController;
use App\Http\Controllers\BapNumberController;
use App\Http\Controllers\EmptyMenuPageController;
use App\Http\Controllers\LhpController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StoreMasterController;
use Illuminate\Support\Facades\Route;

// --- Root redirect ---
Route::get('/', function () {
    if (auth()->check()) {
        return redirect(auth()->user()->getRedirectRoute());
    }

    return redirect()->route('login');
})->name('dashboard');

// --- Profile (Breeze default) ---
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/admin', fn () => redirect()->route('admin.dashboard'));

// ==========================================
// ADMIN & CHIEF ROUTES (VUE + INERTIA)
// ==========================================
Route::middleware(['auth', 'role:admin|chief'])->prefix('admin')->name('admin.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/export', [AdminDashboardController::class, 'export'])->name('dashboard.export');

    // Users
    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/toggle-active', [AdminUserController::class, 'toggleActive'])->name('users.toggle-active');
    Route::patch('/users/{user}/approve', [AdminUserController::class, 'approve'])->name('users.approve');
    Route::patch('/users/{user}/reject', [AdminUserController::class, 'reject'])->name('users.reject');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

    // Stores & CSA Import
    Route::get('/stores', [AdminStoreController::class, 'index'])->name('stores.index');
    Route::get('/stores/create', [AdminStoreController::class, 'create'])->name('stores.create');
    Route::post('/stores', [AdminStoreController::class, 'store'])->name('stores.store');
    Route::get('/stores/download-template', [AdminStoreController::class, 'downloadTemplate'])->name('stores.download-template');
    Route::post('/stores/import-csv', [AdminStoreController::class, 'importCsv'])->name('stores.import-csv');
    Route::get('/stores/{store}/edit', [AdminStoreController::class, 'edit'])->name('stores.edit');
    Route::put('/stores/{store}', [AdminStoreController::class, 'update'])->name('stores.update');
    Route::delete('/stores/{store}', [AdminStoreController::class, 'destroy'])->name('stores.destroy');

    // Master Badan Usaha & Tipe Unit
    Route::get('/store-masters', [StoreMasterController::class, 'index'])->name('store-masters.index');
    Route::get('/store-masters/business-entities/download-template', [StoreMasterController::class, 'downloadBusinessEntityTemplate'])->name('store-masters.business-entities.download-template');
    Route::get('/store-masters/business-entities/export-pack', [StoreMasterController::class, 'exportBusinessEntityPack'])->name('store-masters.business-entities.export-pack');
    Route::post('/store-masters/business-entities/import', [StoreMasterController::class, 'importBusinessEntities'])->name('store-masters.business-entities.import');
    Route::post('/store-masters/business-entities', [StoreMasterController::class, 'storeBusinessEntity'])->name('store-masters.business-entities.store');
    Route::put('/store-masters/business-entities/{businessEntity}', [StoreMasterController::class, 'updateBusinessEntity'])->name('store-masters.business-entities.update');
    Route::patch('/store-masters/business-entities/{businessEntity}/toggle-active', [StoreMasterController::class, 'toggleBusinessEntity'])->name('store-masters.business-entities.toggle-active');
    Route::delete('/store-masters/business-entities/{businessEntity}', [StoreMasterController::class, 'destroyBusinessEntity'])->name('store-masters.business-entities.destroy');
    Route::post('/store-masters/store-types', [StoreMasterController::class, 'storeType'])->name('store-masters.store-types.store');
    Route::put('/store-masters/store-types/{storeType}', [StoreMasterController::class, 'updateType'])->name('store-masters.store-types.update');
    Route::patch('/store-masters/store-types/{storeType}/toggle-active', [StoreMasterController::class, 'toggleType'])->name('store-masters.store-types.toggle-active');
    Route::delete('/store-masters/store-types/{storeType}', [StoreMasterController::class, 'destroyType'])->name('store-masters.store-types.destroy');

    // Audit Categories
    Route::get('/audit-categories', [AdminAuditCategoryController::class, 'index'])->name('audit-categories.index');
    Route::post('/audit-categories', [AdminAuditCategoryController::class, 'store'])->name('audit-categories.store');
    Route::put('/audit-categories/{auditCategory}', [AdminAuditCategoryController::class, 'update'])->name('audit-categories.update');
    Route::patch('/audit-categories/{auditCategory}/toggle-active', [AdminAuditCategoryController::class, 'toggleActive'])->name('audit-categories.toggle-active');
    Route::delete('/audit-categories/{auditCategory}', [AdminAuditCategoryController::class, 'destroy'])->name('audit-categories.destroy');
    Route::post('/audit-categories/{id}/restore', [AdminAuditCategoryController::class, 'restore'])->name('audit-categories.restore');

    // SOP / SE
    Route::get('/sops', [AdminSopController::class, 'index'])->name('sops.index');
    Route::post('/sops', [AdminSopController::class, 'store'])->name('sops.store');
    Route::put('/sops/{sop}', [AdminSopController::class, 'update'])->name('sops.update');
    Route::delete('/sops/{sop}', [AdminSopController::class, 'destroy'])->name('sops.destroy');

    // Notification Rules
    Route::get('/notification-rules', [AdminNotificationRuleController::class, 'index'])->name('notification-rules.index');
    Route::post('/notification-rules', [AdminNotificationRuleController::class, 'store'])->name('notification-rules.store');
    Route::put('/notification-rules/{notificationRule}', [AdminNotificationRuleController::class, 'update'])->name('notification-rules.update');
    Route::patch('/notification-rules/{notificationRule}/toggle-active', [AdminNotificationRuleController::class, 'toggleActive'])->name('notification-rules.toggle-active');
    Route::delete('/notification-rules/{notificationRule}', [AdminNotificationRuleController::class, 'destroy'])->name('notification-rules.destroy');

    // Audits
    Route::get('/audits', [AdminAuditController::class, 'index'])->name('audits.index');
    Route::get('/audits/create', [AdminAuditController::class, 'create'])->name('audits.create');
    Route::post('/audits', [AdminAuditController::class, 'store'])->name('audits.store');
    Route::get('/audits/{audit}', [AdminAuditController::class, 'show'])->name('audits.show');
    Route::get('/audits/{audit}/edit', [AdminAuditController::class, 'edit'])->name('audits.edit');
    Route::put('/audits/{audit}', [AdminAuditController::class, 'update'])->name('audits.update');
    Route::delete('/audits/{audit}', [AdminAuditController::class, 'destroy'])->name('audits.destroy');
    Route::post('/audits/{audit}/findings', [AdminAuditController::class, 'storeFinding'])->name('audits.findings.store');
    Route::post('/audits/notifications/{notification}/send-now', [AdminAuditController::class, 'sendNotificationNow'])->name('audits.notifications.send-now');

    // Findings
    Route::get('/findings', [AdminFindingController::class, 'index'])->name('findings.index');
    Route::get('/findings/export', [AdminFindingController::class, 'export'])->name('findings.export');
    Route::get('/findings/{finding}', [AdminFindingController::class, 'show'])->name('findings.show');
    Route::patch('/findings/{finding}/review-severity', [AdminFindingController::class, 'reviewSeverity'])->name('findings.review-severity');
    Route::patch('/findings/{finding}/recommendation', [AdminFindingController::class, 'updateRecommendation'])->name('findings.recommendation.update');
    Route::patch('/findings/{finding}/close', [AdminFindingController::class, 'close'])->name('findings.close');
    Route::delete('/findings/{finding}', [AdminFindingController::class, 'destroy'])->name('findings.destroy');

    // Action Plans
    Route::get('/action-plans', [AdminActionPlanController::class, 'index'])->name('action-plans.index');
    Route::patch('/action-plans/{actionPlan}', [AdminActionPlanController::class, 'update'])->name('action-plans.update');
    Route::post('/action-plans/{actionPlan}/send-reminder', [AdminActionPlanController::class, 'sendReminder'])->name('action-plans.send-reminder');
    Route::post('/action-plans/broadcast-reminders', [AdminActionPlanController::class, 'broadcastReminders'])->name('action-plans.broadcast-reminders');

    // Reports
    Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export-findings', [AdminReportController::class, 'exportFindings'])->name('reports.export-findings');
    Route::get('/reports/export-period', [AdminReportController::class, 'exportPeriod'])->name('reports.export-period');
    Route::get('/reports/export-stores', [AdminReportController::class, 'exportStores'])->name('reports.export-stores');
    Route::get('/reports/export-summary', [AdminReportController::class, 'exportSummary'])->name('reports.export-summary');

    // System Settings, Audit Masters & Maintenance (Admin only)
    Route::middleware('role:admin')->group(function () {
        // Master Jenis Audit & Kelompok Temuan
        Route::get('/audit-masters', [AdminAuditMasterController::class, 'index'])->name('audit-masters.index');
        Route::post('/audit-masters/audit-types', [AdminAuditMasterController::class, 'storeAuditType'])->name('audit-masters.audit-types.store');
        Route::put('/audit-masters/audit-types/{auditType}', [AdminAuditMasterController::class, 'updateAuditType'])->name('audit-masters.audit-types.update');
        Route::patch('/audit-masters/audit-types/{auditType}/toggle-active', [AdminAuditMasterController::class, 'toggleAuditType'])->name('audit-masters.audit-types.toggle-active');
        Route::delete('/audit-masters/audit-types/{auditType}', [AdminAuditMasterController::class, 'destroyAuditType'])->name('audit-masters.audit-types.destroy');

        Route::post('/audit-masters/finding-topics', [AdminAuditMasterController::class, 'storeFindingTopic'])->name('audit-masters.finding-topics.store');
        Route::put('/audit-masters/finding-topics/{findingTopic}', [AdminAuditMasterController::class, 'updateFindingTopic'])->name('audit-masters.finding-topics.update');
        Route::patch('/audit-masters/finding-topics/{findingTopic}/move', [AdminAuditMasterController::class, 'moveFindingTopic'])->name('audit-masters.finding-topics.move');
        Route::patch('/audit-masters/finding-topics/{findingTopic}/toggle-active', [AdminAuditMasterController::class, 'toggleFindingTopic'])->name('audit-masters.finding-topics.toggle-active');
        Route::delete('/audit-masters/finding-topics/{findingTopic}', [AdminAuditMasterController::class, 'destroyFindingTopic'])->name('audit-masters.finding-topics.destroy');

        // Master Form Ceklis Audit
        Route::get('/checklist-masters', [AdminChecklistMasterController::class, 'index'])->name('checklist-masters.index');
        Route::post('/checklist-masters/templates', [AdminChecklistMasterController::class, 'storeTemplate'])->name('checklist-masters.templates.store');
        Route::put('/checklist-masters/templates/{template}', [AdminChecklistMasterController::class, 'updateTemplate'])->name('checklist-masters.templates.update');
        Route::patch('/checklist-masters/templates/{template}/toggle-active', [AdminChecklistMasterController::class, 'toggleTemplate'])->name('checklist-masters.templates.toggle-active');
        Route::delete('/checklist-masters/templates/{template}', [AdminChecklistMasterController::class, 'destroyTemplate'])->name('checklist-masters.templates.destroy');

        Route::post('/checklist-masters/templates/{template}/sections', [AdminChecklistMasterController::class, 'storeSection'])->name('checklist-masters.sections.store');
        Route::put('/checklist-masters/sections/{section}', [AdminChecklistMasterController::class, 'updateSection'])->name('checklist-masters.sections.update');
        Route::patch('/checklist-masters/sections/{section}/move', [AdminChecklistMasterController::class, 'moveSection'])->name('checklist-masters.sections.move');
        Route::delete('/checklist-masters/sections/{section}', [AdminChecklistMasterController::class, 'destroySection'])->name('checklist-masters.sections.destroy');

        Route::post('/checklist-masters/sections/{section}/items', [AdminChecklistMasterController::class, 'storeItem'])->name('checklist-masters.items.store');
        Route::put('/checklist-masters/items/{item}', [AdminChecklistMasterController::class, 'updateItem'])->name('checklist-masters.items.update');
        Route::patch('/checklist-masters/items/{item}/move', [AdminChecklistMasterController::class, 'moveItem'])->name('checklist-masters.items.move');
        Route::delete('/checklist-masters/items/{item}', [AdminChecklistMasterController::class, 'destroyItem'])->name('checklist-masters.items.destroy');

        Route::get('/settings', [SystemSettingController::class, 'index'])->name('settings.index');
        Route::post('/settings/toggle-demo-accounts', [SystemSettingController::class, 'toggleDemoAccounts'])->name('settings.toggle-demo-accounts');
        Route::post('/settings/hidden-menus', [SystemSettingController::class, 'updateHiddenMenus'])->name('settings.hidden-menus.update');
        Route::post('/settings/reset-transactional', [SystemSettingController::class, 'resetTransactional'])->name('settings.reset-transactional');
        Route::post('/settings/factory-reset', [SystemSettingController::class, 'factoryReset'])->name('settings.factory-reset');
    });
});

// ==========================================
// COORDINATOR, ASMEN, CHIEF ROUTES (KOORDINATOR AUDIT)
// ==========================================
Route::middleware(['auth', 'role:coordinator|asmen|chief|admin'])->prefix('coordinator')->name('coordinator.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [CoordinatorDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/export', [CoordinatorDashboardController::class, 'export'])->name('dashboard.export');

    // Stores & CSA Import (Koordinator)
    Route::get('/stores', [CoordinatorStoreController::class, 'index'])->name('stores.index');
    Route::get('/stores/create', [CoordinatorStoreController::class, 'create'])->name('stores.create');
    Route::post('/stores', [CoordinatorStoreController::class, 'store'])->name('stores.store');
    Route::get('/stores/download-template', [CoordinatorStoreController::class, 'downloadTemplate'])->name('stores.download-template');
    Route::post('/stores/import-csv', [CoordinatorStoreController::class, 'importCsv'])->name('stores.import-csv');
    Route::get('/stores/{store}/edit', [CoordinatorStoreController::class, 'edit'])->name('stores.edit');
    Route::put('/stores/{store}', [CoordinatorStoreController::class, 'update'])->name('stores.update');
    Route::delete('/stores/{store}', [CoordinatorStoreController::class, 'destroy'])->name('stores.destroy');

    // Master Badan Usaha & Tipe Unit (Koordinator)
    Route::get('/store-masters', [StoreMasterController::class, 'index'])->name('store-masters.index');
    Route::get('/store-masters/business-entities/download-template', [StoreMasterController::class, 'downloadBusinessEntityTemplate'])->name('store-masters.business-entities.download-template');
    Route::get('/store-masters/business-entities/export-pack', [StoreMasterController::class, 'exportBusinessEntityPack'])->name('store-masters.business-entities.export-pack');
    Route::post('/store-masters/business-entities/import', [StoreMasterController::class, 'importBusinessEntities'])->name('store-masters.business-entities.import');
    Route::post('/store-masters/business-entities', [StoreMasterController::class, 'storeBusinessEntity'])->name('store-masters.business-entities.store');
    Route::put('/store-masters/business-entities/{businessEntity}', [StoreMasterController::class, 'updateBusinessEntity'])->name('store-masters.business-entities.update');
    Route::patch('/store-masters/business-entities/{businessEntity}/toggle-active', [StoreMasterController::class, 'toggleBusinessEntity'])->name('store-masters.business-entities.toggle-active');
    Route::delete('/store-masters/business-entities/{businessEntity}', [StoreMasterController::class, 'destroyBusinessEntity'])->name('store-masters.business-entities.destroy');
    Route::post('/store-masters/store-types', [StoreMasterController::class, 'storeType'])->name('store-masters.store-types.store');
    Route::put('/store-masters/store-types/{storeType}', [StoreMasterController::class, 'updateType'])->name('store-masters.store-types.update');
    Route::patch('/store-masters/store-types/{storeType}/toggle-active', [StoreMasterController::class, 'toggleType'])->name('store-masters.store-types.toggle-active');
    Route::delete('/store-masters/store-types/{storeType}', [StoreMasterController::class, 'destroyType'])->name('store-masters.store-types.destroy');

    // Severity Reviews / Findings
    Route::get('/findings', [CoordinatorFindingController::class, 'index'])->name('findings.index');
    Route::get('/findings/export', [CoordinatorFindingController::class, 'export'])->name('findings.export');
    Route::get('/audits/{audit}/findings/create', [CoordinatorFindingController::class, 'create'])->name('findings.create');
    Route::post('/audits/{audit}/findings', [CoordinatorFindingController::class, 'store'])->name('findings.store');
    Route::post('/audits/{audit}/findings/batch', [CoordinatorFindingController::class, 'storeBatch'])->name('findings.store-batch');
    Route::get('/findings/{finding}', [CoordinatorFindingController::class, 'show'])->name('findings.show');
    Route::delete('/findings/{finding}', [CoordinatorFindingController::class, 'destroy'])->name('findings.destroy');
    Route::patch('/findings/{finding}/action-plan', [CoordinatorFindingController::class, 'updateActionPlan'])->name('findings.action-plan.update');
    Route::patch('/findings/{finding}/review-severity', [CoordinatorFindingController::class, 'reviewSeverity'])->name('findings.review-severity');
    Route::patch('/findings/{finding}/recommendation', [CoordinatorFindingController::class, 'updateRecommendation'])->name('findings.recommendation.update');
    Route::patch('/findings/{finding}/close', [CoordinatorFindingController::class, 'close'])->name('findings.close');

    // Finding Quality Reports & Monitoring
    Route::get('/finding-qualities', [AuditorQualityFindingController::class, 'index'])->name('finding-qualities.index');
    Route::get('/finding-qualities/export-excel', [AuditorQualityFindingController::class, 'exportExcel'])->name('finding-qualities.export-excel');
    Route::get('/finding-qualities/create', [AuditorQualityFindingController::class, 'create'])->name('finding-qualities.create');
    Route::post('/finding-qualities', [AuditorQualityFindingController::class, 'store'])->name('finding-qualities.store');
    Route::get('/finding-qualities/{findingQuality}', [AuditorQualityFindingController::class, 'show'])->name('finding-qualities.show');
    Route::delete('/finding-qualities/{findingQuality}', [AuditorQualityFindingController::class, 'destroy'])->name('finding-qualities.destroy');

    // Audits Monitoring & Management
    Route::get('/audits', [CoordinatorAuditController::class, 'index'])->name('audits.index');
    Route::get('/audits/create', [CoordinatorAuditController::class, 'create'])->name('audits.create');
    Route::post('/audits', [CoordinatorAuditController::class, 'store'])->name('audits.store');
    Route::get('/audits/{audit}', [CoordinatorAuditController::class, 'show'])->name('audits.show');
    Route::get('/audits/{audit}/edit', [CoordinatorAuditController::class, 'edit'])->name('audits.edit');
    Route::put('/audits/{audit}', [CoordinatorAuditController::class, 'update'])->name('audits.update');
    Route::delete('/audits/{audit}', [CoordinatorAuditController::class, 'destroy'])->name('audits.destroy');
    Route::post('/audits/{audit}/documents', [AuditorAuditDocumentController::class, 'store'])->name('audits.documents.store');
    Route::patch('/documents/{document}/receipt-proof', [AuditorAuditDocumentController::class, 'updateReceiptProof'])->name('documents.receipt-proof.update');
    Route::delete('/documents/{document}', [AuditorAuditDocumentController::class, 'destroy'])->name('documents.destroy');
    Route::post('/audits/notifications/{notification}/send-now', [CoordinatorAuditController::class, 'sendNotificationNow'])->name('audits.notifications.send-now');

    // Notification Rules (Jadwal Audit & Reminder Action Plan)
    Route::get('/notification-rules', [AdminNotificationRuleController::class, 'index'])->name('notification-rules.index');
    Route::post('/notification-rules', [AdminNotificationRuleController::class, 'store'])->name('notification-rules.store');
    Route::put('/notification-rules/{notificationRule}', [AdminNotificationRuleController::class, 'update'])->name('notification-rules.update');
    Route::patch('/notification-rules/{notificationRule}/toggle-active', [AdminNotificationRuleController::class, 'toggleActive'])->name('notification-rules.toggle-active');
    Route::delete('/notification-rules/{notificationRule}', [AdminNotificationRuleController::class, 'destroy'])->name('notification-rules.destroy');

    // Action Plans
    Route::get('/action-plans', [CoordinatorActionPlanController::class, 'index'])->name('action-plans.index');
    Route::patch('/action-plans/{actionPlan}', [CoordinatorActionPlanController::class, 'update'])->name('action-plans.update');
    Route::post('/action-plans/{actionPlan}/send-reminder', [CoordinatorActionPlanController::class, 'sendReminder'])->name('action-plans.send-reminder');
    Route::post('/action-plans/broadcast-reminders', [CoordinatorActionPlanController::class, 'broadcastReminders'])->name('action-plans.broadcast-reminders');

    // Reports
    Route::get('/reports', [CoordinatorReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export-findings', [CoordinatorReportController::class, 'exportFindings'])->name('reports.export-findings');
    Route::get('/reports/export-period', [CoordinatorReportController::class, 'exportPeriod'])->name('reports.export-period');
    Route::get('/reports/export-stores', [CoordinatorReportController::class, 'exportStores'])->name('reports.export-stores');
    Route::get('/reports/export-summary', [CoordinatorReportController::class, 'exportSummary'])->name('reports.export-summary');
});

// ==========================================
// AUDITOR ROUTES
// ==========================================
Route::middleware(['auth', 'role:auditor'])->prefix('auditor')->name('auditor.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [AuditorDashboardController::class, 'index'])->name('dashboard');

    // Audits
    Route::get('/audits', [AuditorAuditController::class, 'index'])->name('audits.index');
    Route::get('/audits/{audit}', [AuditorAuditController::class, 'show'])->name('audits.show');

    // Audit Signed Documents (LHP, BAP, Bukti Lapangan)
    Route::post('/audits/{audit}/documents', [AuditorAuditDocumentController::class, 'store'])->name('audits.documents.store');
    Route::patch('/documents/{document}/receipt-proof', [AuditorAuditDocumentController::class, 'updateReceiptProof'])->name('documents.receipt-proof.update');
    Route::delete('/documents/{document}', [AuditorAuditDocumentController::class, 'destroy'])->name('documents.destroy');

    // Findings
    Route::get('/findings', [AuditorFindingController::class, 'index'])->name('findings.index');
    Route::get('/findings/export', [AuditorFindingController::class, 'export'])->name('findings.export');
    Route::get('/audits/{audit}/findings/create', [AuditorFindingController::class, 'create'])->name('findings.create');
    Route::post('/audits/{audit}/findings', [AuditorFindingController::class, 'store'])->name('findings.store');
    Route::post('/audits/{audit}/findings/batch', [AuditorFindingController::class, 'storeBatch'])->name('findings.store-batch');
    Route::get('/findings/{finding}', [AuditorFindingController::class, 'show'])->name('findings.show');
    Route::get('/findings/{finding}/edit', [AuditorFindingController::class, 'edit'])->name('findings.edit');
    Route::patch('/findings/{finding}', [AuditorFindingController::class, 'update'])->name('findings.update');
    Route::delete('/findings/{finding}', [AuditorFindingController::class, 'destroy'])->name('findings.destroy');
    Route::patch('/findings/{finding}/action-plan', [AuditorFindingController::class, 'updateActionPlan'])->name('findings.action-plan.update');
    Route::post('/findings/{finding}/evidences', [AuditorFindingController::class, 'storeEvidence'])->name('findings.evidences.store');

    // Finding Quality Reports
    Route::get('/finding-qualities', [AuditorQualityFindingController::class, 'index'])->name('finding-qualities.index');
    Route::get('/finding-qualities/export-excel', [AuditorQualityFindingController::class, 'exportExcel'])->name('finding-qualities.export-excel');
    Route::get('/finding-qualities/create', [AuditorQualityFindingController::class, 'create'])->name('finding-qualities.create');
    Route::post('/finding-qualities', [AuditorQualityFindingController::class, 'store'])->name('finding-qualities.store');
    Route::get('/finding-qualities/{findingQuality}', [AuditorQualityFindingController::class, 'show'])->name('finding-qualities.show');
    Route::delete('/finding-qualities/{findingQuality}', [AuditorQualityFindingController::class, 'destroy'])->name('finding-qualities.destroy');

    // Reports
    Route::get('/reports', [AuditorReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export-findings', [AuditorReportController::class, 'exportFindings'])->name('reports.export-findings');
    Route::get('/reports/export-period', [AuditorReportController::class, 'exportPeriod'])->name('reports.export-period');
    Route::get('/reports/export-stores', [AuditorReportController::class, 'exportStores'])->name('reports.export-stores');
    Route::get('/reports/export-summary', [AuditorReportController::class, 'exportSummary'])->name('reports.export-summary');

    // Evidence Verification
    Route::get('/verification', [EvidenceVerificationController::class, 'index'])->name('verification.index');
    Route::patch('/evidences/{evidence}/approve', [EvidenceVerificationController::class, 'approve'])->name('evidences.approve');
    Route::patch('/evidences/{evidence}/reject', [EvidenceVerificationController::class, 'reject'])->name('evidences.reject');
});

// ==========================================
// SHARED AUDIT MODULE PAGES (ADMIN, COORDINATOR, AUDITOR)
// ==========================================
Route::middleware(['auth', 'role:admin|chief|coordinator|asmen|auditor'])->group(function () {
    Route::get('/lhp', [LhpController::class, 'index'])->name('lhp.index');
    Route::get('/lhp/export-excel', [LhpController::class, 'exportExcel'])->name('lhp.export-excel');
    Route::get('/lhp/export-pdf', [LhpController::class, 'exportPdf'])->name('lhp.export-pdf');

    Route::get('/bap', [BapController::class, 'index'])->name('bap.index');

    Route::middleware(['role:admin'])->group(function () {
        Route::get('/bap/create', [BapController::class, 'create'])->name('bap.create');
        Route::post('/bap', [BapController::class, 'store'])->name('bap.store');
        Route::get('/bap/{bap}/edit', [BapController::class, 'edit'])->name('bap.edit')->whereNumber('bap');
        Route::put('/bap/{bap}', [BapController::class, 'update'])->name('bap.update')->whereNumber('bap');
        Route::delete('/bap/{bap}', [BapController::class, 'destroy'])->name('bap.destroy')->whereNumber('bap');

        Route::get('/nomor-bap-audit/export-excel', [BapNumberController::class, 'exportExcel'])->name('bap-numbers.export-excel');
        Route::post('/nomor-bap-audit/sync-baps', [BapNumberController::class, 'syncBaps'])->name('bap-numbers.sync-baps');
        Route::post('/nomor-bap-audit', [BapNumberController::class, 'store'])->name('bap-numbers.store');
        Route::put('/nomor-bap-audit/{bapNumber}', [BapNumberController::class, 'update'])->name('bap-numbers.update');
        Route::put('/nomor-bap-audit/{bapNumber}/checker', [BapNumberController::class, 'saveChecker'])->name('bap-numbers.checker');
        Route::post('/nomor-bap-audit/{bapNumber}/upload-bap', [BapNumberController::class, 'uploadBap'])->name('bap-numbers.upload-bap')->whereNumber('bapNumber');
        Route::post('/nomor-bap-audit/{bapNumber}/revision-notes', [BapNumberController::class, 'storeRevisionNote'])->name('bap-numbers.revision-notes.store');
        Route::patch('/nomor-bap-audit/revision-notes/{revisionNote}/resolve', [BapNumberController::class, 'toggleRevisionNoteResolved'])->name('bap-numbers.revision-notes.resolve');
        Route::delete('/nomor-bap-audit/revision-notes/{revisionNote}', [BapNumberController::class, 'destroyRevisionNote'])->name('bap-numbers.revision-notes.destroy');
        Route::delete('/nomor-bap-audit/{bapNumber}', [BapNumberController::class, 'destroy'])->name('bap-numbers.destroy');
    });

    Route::middleware(['role:admin|coordinator'])->group(function () {
        Route::patch('/nomor-bap-audit/{bapNumber}/number', [BapNumberController::class, 'updateNumber'])->name('bap-numbers.update-number')->whereNumber('bapNumber');
        Route::post('/nomor-bap-audit/{bapNumber}/annotated-pdf', [BapNumberController::class, 'saveAnnotatedPdf'])->name('bap-numbers.annotated-pdf')->whereNumber('bapNumber');
    });

    Route::get('/bap/{bap}', [BapController::class, 'show'])->name('bap.show')->whereNumber('bap');
    Route::get('/bap/{bap}/export-pdf', [BapController::class, 'exportPdf'])->name('bap.export-pdf')->whereNumber('bap');

    Route::get('/nomor-bap-audit', [BapNumberController::class, 'index'])->name('bap-numbers.index');
    Route::get('/nomor-bap-audit/{bapNumber}/preview', [BapNumberController::class, 'preview'])->name('bap-numbers.preview')->whereNumber('bapNumber');
    Route::get('/nomor-bap-audit/revision-notes/{revisionNote}/attachment', [BapNumberController::class, 'revisionNoteAttachment'])->name('bap-numbers.revision-notes.attachment')->whereNumber('revisionNote');

    Route::get('/form-ceklis-audit', [AuditChecklistController::class, 'index'])->name('audit-checklists.index');
    Route::get('/form-ceklis-audit/dashboard', [AuditChecklistController::class, 'dashboard'])->name('audit-checklists.dashboard');
    Route::get('/form-ceklis-audit/check-duplicate', [AuditChecklistController::class, 'checkDuplicate'])->name('audit-checklists.check-duplicate');
    Route::get('/form-ceklis-audit/create', [AuditChecklistController::class, 'create'])->name('audit-checklists.create');
    Route::get('/form-ceklis-audit/export-rekap-excel', [AuditChecklistController::class, 'exportMatrixExcel'])->name('audit-checklists.export-matrix-excel');
    Route::post('/form-ceklis-audit', [AuditChecklistController::class, 'store'])->name('audit-checklists.store');
    Route::get('/form-ceklis-audit/{auditChecklist}', [AuditChecklistController::class, 'show'])->name('audit-checklists.show');
    Route::get('/form-ceklis-audit/{auditChecklist}/edit', [AuditChecklistController::class, 'edit'])->name('audit-checklists.edit');
    Route::put('/form-ceklis-audit/{auditChecklist}', [AuditChecklistController::class, 'update'])->name('audit-checklists.update');
    Route::delete('/form-ceklis-audit/{auditChecklist}', [AuditChecklistController::class, 'destroy'])->name('audit-checklists.destroy');
    Route::get('/form-ceklis-audit/{auditChecklist}/export-excel', [AuditChecklistController::class, 'exportExcel'])->name('audit-checklists.export-excel');
    Route::get('/form-ceklis-audit/{auditChecklist}/export-pdf', [AuditChecklistController::class, 'exportPdf'])->name('audit-checklists.export-pdf');
});

// ==========================================
// IN-APP NOTIFICATIONS (ALL AUTHENTICATED USERS)
// ==========================================
Route::middleware(['auth'])->group(function () {
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('/audits/{audit}/request-approval', [AuditClosureRequestController::class, 'toggle'])->name('audits.request-approval.toggle');
});

// ==========================================
// MOBILE APPROVAL LANDING PAGE (TOKEN LINK FROM WA / IAMS)
// ==========================================
Route::get('/approval-audit/{token}', [AuditClosureRequestController::class, 'showApprovalPage'])->middleware('auth')->name('audit-approval.show');
Route::post('/approval-audit/{token}/approve', [AuditClosureRequestController::class, 'approve'])->middleware('auth')->name('audit-approval.approve');
Route::post('/approval-audit/{token}/reject', [AuditClosureRequestController::class, 'reject'])->middleware('auth')->name('audit-approval.reject');

require __DIR__ . '/auth.php';
