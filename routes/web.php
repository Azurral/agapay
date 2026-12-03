<?php

use App\Http\Controllers\AcknowledgmentReceiptController;
use App\Http\Controllers\AppearanceController;
use App\Http\Controllers\AssistanceRequestController;
use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BeneficiaryController;
use App\Http\Controllers\BeneficiaryLookupController;
use App\Http\Controllers\BeneficiaryRegistrationController;
use App\Http\Controllers\ClaimingController;
use App\Http\Controllers\DamageExportController;
use App\Http\Controllers\DamagePhotoController;
use App\Http\Controllers\DamageReferenceController;
use App\Http\Controllers\DamageReportActionController;
use App\Http\Controllers\DamageReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DistributionCycleController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FarmerNeedController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InterventionController;
use App\Http\Controllers\InterventionRecordActionController;
use App\Http\Controllers\InterventionRecordController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RequestWorkflowController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\RsbsaRequestController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SidebarController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\SystemUpdateController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ValidationProofController;
use App\Http\Controllers\WalkInApprovalController;
use App\Models\Intervention;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/switch-account', [LoginController::class, 'switch'])->name('account.switch');
    Route::post('/account/sidebar', SidebarController::class)->middleware('active')->name('account.sidebar');
    Route::post('/account/appearance', AppearanceController::class)->middleware('active')->name('account.appearance');
});

// The public landing page, for everyone; its Log in button takes signed-in users straight to their dashboard.
Route::view('/', 'welcome')->name('home');
Route::view('/privacy', 'privacy')->name('privacy');

Route::middleware(['auth', 'active', 'password.changed'])->group(function () {
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->name('password.update');
    Route::get('/dashboard', DashboardController::class)->middleware('can:dashboard.view')->name('dashboard');
    // Customizable home page: the widgets this user shows (or back to the role's defaults).
    Route::put('/account/dashboard', [DashboardController::class, 'customize'])->middleware('can:dashboard.view')->name('dashboard.customize');
    // The process between offices, step by step (panel, Dec 4).
    Route::view('/how-it-works', 'how-it-works')->middleware('can:dashboard.view')->name('how-it-works');
    // The bell: each account's own notifications.
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/audit-trail', [AuditTrailController::class, 'index'])->middleware('can:audit.view')->name('audit.index');

    Route::get('/search', SearchController::class)->middleware('can:beneficiaries.view')->name('search');

    Route::get('/beneficiaries', [BeneficiaryController::class, 'index'])->middleware('can:beneficiaries.manage')->name('beneficiaries.index');
    // Registered before /beneficiaries/{beneficiary} so "create" is not read as a profile id.
    Route::get('/beneficiaries/create', [BeneficiaryRegistrationController::class, 'create'])->middleware('can:rsbsa.register')->name('beneficiaries.create');
    Route::post('/beneficiaries', [BeneficiaryRegistrationController::class, 'store'])->middleware('can:rsbsa.register')->name('beneficiaries.store');
    // Claiming: the calendar of claiming days, each cycle's acknowledgment sheets and signed copies, and the
    // verification of records left unclaimed after the claiming period (forwarded to the next date, or closed).
    Route::middleware('can:claiming.view')->group(function () {
        Route::get('/claiming', [ClaimingController::class, 'index'])->name('claiming.index');
        Route::get('/claiming/{cycle}', [ClaimingController::class, 'show'])->name('claiming.show');
        Route::get('/claiming/signed/{sheet}', [ClaimingController::class, 'downloadSigned'])->name('claiming.signed.download');
    });
    Route::get('/claiming/{cycle}/sheet', [ClaimingController::class, 'sheet'])->middleware('can:reports.generate')->name('claiming.sheet');
    Route::get('/claiming/{cycle}/list/{kind}', [ClaimingController::class, 'list'])->whereIn('kind', ['final', 'unclaimed'])
        ->middleware('can:reports.generate')->name('claiming.list');
    Route::post('/claiming/{cycle}/signed', [ClaimingController::class, 'storeSigned'])->middleware('can:interventions.claim')->name('claiming.signed');
    Route::middleware('can:interventions.validate')->group(function () {
        Route::post('/claiming/records/{record}/forward', [ClaimingController::class, 'forward'])->name('claiming.forward');
        Route::post('/claiming/records/{record}/close', [ClaimingController::class, 'close'])->name('claiming.close');
    });

    // Walk-in verification (no ghost farmers): the Administrator approves or rejects each hand-entered registration.
    Route::middleware('can:beneficiaries.approve')->group(function () {
        Route::get('/beneficiaries/approvals', [WalkInApprovalController::class, 'index'])->name('beneficiaries.approvals');
        Route::post('/beneficiaries/{beneficiary}/approve', [WalkInApprovalController::class, 'approve'])->name('beneficiaries.approve');
        Route::post('/beneficiaries/{beneficiary}/reject', [WalkInApprovalController::class, 'reject'])->name('beneficiaries.reject');
    });
    Route::get('/beneficiaries/{beneficiary}/valid-id', [WalkInApprovalController::class, 'photo'])->middleware('can:beneficiaries.view')->name('beneficiaries.valid-id');
    Route::middleware('can:beneficiaries.approve')->group(function () {
        Route::post('/validation-proofs/{proof}/approve', [ValidationProofController::class, 'approve'])->name('validation-proofs.approve');
        Route::post('/validation-proofs/{proof}/reject', [ValidationProofController::class, 'reject'])->name('validation-proofs.reject');
    });
    Route::get('/validation-proofs/{proof}/file', [ValidationProofController::class, 'file'])
        ->middleware('can.any:beneficiaries.approve,interventions.validate')->name('validation-proofs.file');
    Route::get('/beneficiaries/{beneficiary}/ownership-proof', [WalkInApprovalController::class, 'ownershipProof'])->middleware('can:beneficiaries.view')->name('beneficiaries.ownership-proof');
    Route::get('/beneficiaries/{beneficiary}/rsbsa-form-scan', [WalkInApprovalController::class, 'formScan'])->middleware('can:beneficiaries.view')->name('beneficiaries.rsbsa-form-scan');
    Route::get('/beneficiaries/{beneficiary}/rsbsa-id', [WalkInApprovalController::class, 'rsbsaPhoto'])->middleware('can:beneficiaries.view')->name('beneficiaries.rsbsa-id');
    Route::get('/beneficiaries/{beneficiary}/rsbsa-slip/{kind}', [BeneficiaryController::class, 'rsbsaSlip'])->whereIn('kind', ['a', 'b'])
        ->middleware('can:beneficiaries.view')->name('beneficiaries.rsbsa-slip');
    Route::get('/beneficiaries/{beneficiary}/rsbsa-form', [BeneficiaryController::class, 'rsbsaForm'])->middleware('can:beneficiaries.view')->name('beneficiaries.rsbsa-form');
    Route::get('/beneficiaries/{beneficiary}', [BeneficiaryController::class, 'show'])->middleware('can:beneficiaries.view')->name('beneficiaries.show');
    Route::put('/beneficiaries/{beneficiary}', [BeneficiaryController::class, 'update'])->middleware('can:beneficiaries.manage')->name('beneficiaries.update');

    Route::middleware('can:interventions.view')->group(function () {
        Route::get('/interventions', [InterventionController::class, 'index'])->name('interventions.index');
        Route::get('/interventions/da', [InterventionController::class, 'list'])->defaults('source', Intervention::SOURCE_DA)->name('interventions.da');
    });
    Route::get('/interventions/lgu', [InterventionController::class, 'list'])->defaults('source', Intervention::SOURCE_LGU)
        ->middleware('can:interventions.view_lgu')->name('interventions.lgu');
    Route::middleware('can:interventions.archive')->group(function () {
        Route::get('/interventions/{source}/archived', [InterventionController::class, 'archived'])
            ->whereIn('source', Intervention::SOURCES)->name('interventions.archived');
        Route::post('/intervention-records/{record}/archive', [InterventionRecordActionController::class, 'archive'])->name('intervention-records.archive');
        Route::post('/intervention-records/{record}/restore', [InterventionRecordActionController::class, 'restore'])
            ->withTrashed()->name('intervention-records.restore');
    });
    Route::middleware('can:intervention_records.manage')->group(function () {
        Route::get('/intervention-records', [InterventionRecordController::class, 'index'])->name('intervention-records.index');
        // DA adds the records (group, Dec 3); OMAG keeps the list to edit and claim.
        Route::get('/intervention-records/create', [InterventionRecordController::class, 'create'])->middleware('can:intervention_records.create')->name('intervention-records.create');
        Route::post('/intervention-records', [InterventionRecordController::class, 'store'])->middleware('can:intervention_records.create')->name('intervention-records.store');
        Route::get('/intervention-records/{record}/edit', [InterventionRecordController::class, 'edit'])->name('intervention-records.edit');
        Route::put('/intervention-records/{record}', [InterventionRecordController::class, 'update'])->name('intervention-records.update');
    });
    Route::get('/stocks', [StockController::class, 'index'])->middleware('can:stocks.view')->name('stocks.index');
    Route::get('/inventory', [InventoryController::class, 'index'])->middleware('can:inventory.view')->name('inventory.index');
    Route::post('/inventory/movements', [InventoryController::class, 'storeMovement'])->middleware('can:inventory.manage')->name('inventory.movements.store');
    Route::middleware('can:inventory.manage')->group(function () {
        Route::post('/inventory/items', [InventoryController::class, 'storeItem'])->name('inventory.items.store');
        Route::put('/inventory/items/{item}', [InventoryController::class, 'updateItem'])->name('inventory.items.update');
    });
    // Farmer search for the Add Record and New Damage Report forms (existing profiles only).
    Route::get('/beneficiary-lookup', BeneficiaryLookupController::class)
        ->middleware('can.any:intervention_records.manage,damage.create,requests.create')->name('beneficiaries.lookup');

    Route::middleware('can:requests.create')->group(function () {
        Route::get('/assistance-requests/create', [AssistanceRequestController::class, 'create'])->name('assistance-requests.create');
        Route::post('/assistance-requests', [AssistanceRequestController::class, 'store'])->name('assistance-requests.store');
    });
    // Only OMAG exports (group, Nov 30): no file goes back and forth between offices.
    Route::get('/assistance-requests/export', [AssistanceRequestController::class, 'export'])
        ->middleware(['can:requests.view', 'can:export.run'])->name('assistance-requests.export');
    Route::get('/assistance-requests/{assistanceRequest}/photos/{photo}', [AssistanceRequestController::class, 'photo'])
        ->middleware('can.any:requests.view,requests.create')->name('assistance-requests.photo');
    // A request's way between offices (panel, Dec 4): the list, its page, and the step of the office whose turn it is.
    Route::middleware('can.any:requests.view,requests.create')->group(function () {
        Route::get('/requests', [RequestWorkflowController::class, 'index'])->name('assistance-requests.index');
        Route::get('/assistance-requests/{assistanceRequest}', [RequestWorkflowController::class, 'show'])->name('assistance-requests.show');
    });
    Route::post('/requests/send', [RequestWorkflowController::class, 'sendGroup'])->middleware('can:requests.forward')->name('assistance-requests.send-group');
    Route::post('/assistance-requests/{assistanceRequest}/forward', [RequestWorkflowController::class, 'forward'])->middleware('can:requests.forward')->name('assistance-requests.forward');
    Route::post('/assistance-requests/{assistanceRequest}/decline', [RequestWorkflowController::class, 'decline'])->middleware('can:requests.forward')->name('assistance-requests.decline');
    Route::post('/assistance-requests/{assistanceRequest}/lgu', [RequestWorkflowController::class, 'confirmLgu'])->middleware('can:requests.confirm_lgu')->name('assistance-requests.lgu');
    Route::post('/assistance-requests/{assistanceRequest}/decide', [RequestWorkflowController::class, 'decide'])->middleware('can:requests.decide')->name('assistance-requests.decide');
    // Farmer Needs Survey: OMAG records; DA and LGU see the totals for the planning workshop.
    Route::get('/farmer-needs', [FarmerNeedController::class, 'index'])->middleware('can:needs.view')->name('farmer-needs.index');
    Route::get('/farmer-needs/export', [FarmerNeedController::class, 'export'])->middleware(['can:needs.view', 'can:export.run'])->name('farmer-needs.export');
    Route::post('/farmer-needs', [FarmerNeedController::class, 'store'])->middleware('can:needs.manage')->name('farmer-needs.store');
    Route::delete('/farmer-needs/{farmerNeed}', [FarmerNeedController::class, 'destroy'])->middleware('can:needs.manage')->name('farmer-needs.destroy');
    // RSBSA number requests: OMAG asks → DA assigns the number.
    Route::middleware('can:rsbsa_requests.view')->group(function () {
        Route::get('/rsbsa-requests', [RsbsaRequestController::class, 'index'])->name('rsbsa-requests.index');
        Route::get('/rsbsa-requests/{rsbsaRequest}', [RsbsaRequestController::class, 'show'])->name('rsbsa-requests.show');
    });
    Route::post('/beneficiaries/{beneficiary}/rsbsa-request', [RsbsaRequestController::class, 'store'])->middleware('can:rsbsa.register')->name('rsbsa-requests.store');
    Route::post('/rsbsa-requests/{rsbsaRequest}/decide', [RsbsaRequestController::class, 'decide'])->middleware('can:requests.decide')->name('rsbsa-requests.decide');
    Route::post('/rsbsa-requests/{rsbsaRequest}/messages', [RsbsaRequestController::class, 'message'])->middleware('can:messages.post')->name('rsbsa-requests.message');
    // Acknowledgment receipts between offices: farmers sign → OMAG signs → APCO signs (DA) → DA or LGU receives.
    Route::middleware('can:ar.view')->group(function () {
        Route::get('/receipts', [AcknowledgmentReceiptController::class, 'index'])->name('receipts.index');
        Route::get('/receipts/{receipt}', [AcknowledgmentReceiptController::class, 'show'])->name('receipts.show');
        Route::get('/receipts/{receipt}/print', [AcknowledgmentReceiptController::class, 'print'])->name('receipts.print');
        Route::get('/receipts/{receipt}/signature/{which}', [AcknowledgmentReceiptController::class, 'signature'])
            ->whereIn('which', ['omag', 'apco', 'receiver'])->name('receipts.signature');
    });
    Route::post('/receipts/{receipt}/sign', [AcknowledgmentReceiptController::class, 'sign'])->middleware('can:ar.sign')->name('receipts.sign');
    Route::post('/receipts/{receipt}/receive', [AcknowledgmentReceiptController::class, 'receive'])->middleware('can:ar.receive')->name('receipts.receive');
    Route::post('/receipts/{receipt}/messages', [AcknowledgmentReceiptController::class, 'message'])->middleware('can:messages.post')->name('receipts.message');
    Route::post('/assistance-requests/{assistanceRequest}/messages', [RequestWorkflowController::class, 'message'])->middleware('can:messages.post')->name('assistance-requests.message');

    Route::middleware('can:damage.create')->group(function () {
        Route::get('/damage-reports/create', [DamageReportController::class, 'create'])->name('damage.create');
        Route::post('/damage-reports', [DamageReportController::class, 'store'])->name('damage.store');
        Route::get('/damage-reports/staged-photos/{token}', [DamageReportController::class, 'stagedPhoto'])->name('damage.staged-photos.show');
        Route::get('/damage-reports/{report}/edit', [DamageReportController::class, 'edit'])->name('damage.edit');
        Route::put('/damage-reports/{report}', [DamageReportController::class, 'update'])->name('damage.update');
    });
    Route::middleware('can:damage.view')->group(function () {
        Route::get('/damage-reports', [DamageReportController::class, 'index'])->name('damage.index');
        // Before /damage-reports/{report}, so "export" and "pdf" are not read as report ids.
        Route::get('/damage-reports/export', [DamageExportController::class, 'excel'])->middleware('can:export.run')->name('damage.export');
        Route::get('/damage-reports/pdf', [DamageExportController::class, 'pdf'])->middleware('can:reports.generate')->name('damage.pdf');
        Route::get('/damage-reports/{report}', [DamageReportController::class, 'show'])->withTrashed()->name('damage.show');
        Route::get('/damage-photos/{photo}', DamagePhotoController::class)->name('damage.photos.show');
    });

    Route::post('/damage-reports/{report}/validate', [DamageReportActionController::class, 'validate'])
        ->middleware('can:damage.validate')->name('damage.validate');
    Route::middleware('can:damage.configure')->group(function () {
        Route::put('/damage-reference/crops', [DamageReferenceController::class, 'updateCrops'])->name('damage.crops.update');
        Route::post('/damage-reference/disasters', [DamageReferenceController::class, 'storeDisaster'])->name('damage.disasters.store');
        Route::post('/damage-reports/{report}/archive', [DamageReportActionController::class, 'archive'])->name('damage.archive');
        Route::post('/damage-reports/{report}/restore', [DamageReportActionController::class, 'restore'])->withTrashed()->name('damage.restore');
    });

    Route::post('/system/update', [SystemUpdateController::class, 'store'])->middleware('can:users.manage')->name('system.update');
    Route::get('/system/update/status', [SystemUpdateController::class, 'status'])->middleware('can:users.manage')->name('system.update.status');
    Route::middleware('can:programs.manage')->group(function () {
        Route::get('/programs', [ProgramController::class, 'index'])->name('programs.index');
        Route::post('/programs', [ProgramController::class, 'store'])->name('programs.store');
        Route::put('/programs/{program}', [ProgramController::class, 'update'])->name('programs.update');
    });
    Route::middleware('can:cycles.manage')->group(function () {
        Route::get('/distribution-cycles', [DistributionCycleController::class, 'index'])->name('cycles.index');
        Route::post('/distribution-cycles', [DistributionCycleController::class, 'store'])->name('cycles.store');
        Route::put('/distribution-cycles/{cycle}', [DistributionCycleController::class, 'update'])->name('cycles.update');
        Route::post('/claiming/schedule', [DistributionCycleController::class, 'schedule'])->name('claiming.schedule');
    });

    Route::middleware('can:reports.generate')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
        Route::get('/reports/{report}/download', [ReportController::class, 'download'])->name('reports.download');
    });

    Route::middleware('can:export.run')->group(function () {
        Route::get('/export', [ExportController::class, 'index'])->name('export.index');
        Route::get('/export/download', [ExportController::class, 'download'])->name('export.download');
    });
    Route::middleware('can:import.run')->group(function () {
        Route::get('/import', [ImportController::class, 'index'])->name('import.index');
        Route::post('/import', [ImportController::class, 'store'])->name('import.store');
        Route::post('/import/{batch}/confirm', [ImportController::class, 'confirm'])->name('import.confirm');
        Route::post('/import/{batch}/discard', [ImportController::class, 'discard'])->name('import.discard');
    });
    Route::post('/intervention-records/{record}/validation', [InterventionRecordActionController::class, 'validate'])
        ->middleware('can:interventions.validate')->name('intervention-records.validate');
    Route::middleware('can:interventions.claim')->group(function () {
        Route::post('/intervention-records/{record}/claim', [InterventionRecordActionController::class, 'claim'])->name('intervention-records.claim');
        Route::post('/intervention-records/{record}/unclaim', [InterventionRecordActionController::class, 'unclaim'])->name('intervention-records.unclaim');
    });

    Route::middleware('can:users.manage')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    });
    Route::put('/roles/permissions', [RolePermissionController::class, 'update'])
        ->middleware('can:roles.configure')->name('roles.permissions.update');

    // Cloud copy only (BackupController answers 404 on the office copy, which has its own Backup now tool).
    Route::middleware('can:backups.manage')->group(function () {
        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
        Route::get('/backups/{disk}/{file}', [BackupController::class, 'download'])->name('backups.download');
        Route::delete('/backups/{file}', [BackupController::class, 'destroy'])->name('backups.destroy');
    });
});
