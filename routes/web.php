<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\BalanceSyncController;
use App\Http\Controllers\Admin\PerformanceController;
use App\Http\Controllers\Admin\DistrictController;
use App\Http\Controllers\Admin\AccountsController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\ReadingsController;
use App\Http\Controllers\Admin\CsaController;
use App\Http\Controllers\Admin\CsaBulkAssignmentController;
use App\Http\Controllers\Admin\ERPController;
use App\Http\Controllers\Admin\CyclesController;
use App\Http\Controllers\Admin\UtilityController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Admin\MeterReadingCodeController;
use App\Http\Controllers\Admin\MonthlyTemplateController;
use App\Http\Controllers\Admin\DeviceController;
use App\Http\Controllers\Admin\ZoneController;
use App\Http\Controllers\Admin\FlagController;
use App\Http\Controllers\Admin\ReadingVerificationController;
use App\Http\Controllers\Admin\CustomerAccountIssueController;
use App\Http\Controllers\Admin\UnmeteredController;
use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\AccessLoadingController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\MenuController;




use Illuminate\Support\Facades\Route;

    // "/" and the logo: the user's first menu page, through the loading screen when needed.
    Route::get('/', [AccessLoadingController::class, 'home'])->name('home');

    // Loading screen shown once after login (role, permissions and menu into the session).
    Route::middleware('auth')->group(function () {
        Route::get('/loading', [AccessLoadingController::class, 'show'])->name('access.loading');
        Route::post('/loading', [AccessLoadingController::class, 'load'])->name('access.load');
    });


    Route::get('/search', [DashboardController::class, 'search'])->middleware(['auth', 'dashboard', 'can:search.use'])->name('dashboard.search.results');


    Route::middleware(['auth', 'dashboard'])->group(function () {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
        Route::get('/csas/map', [ProfileController::class,'edit'])->middleware('can:readings.csas.view')->name('csas.map');
        Route::get('/readings', [ReadingsController::class,'index'])->middleware('can:readings.meter-readings.view')->name('readings.index');
        Route::get('/accounts', [AccountsController::class,'index'])->middleware('can:readings.accounts.view')->name('accounts.index');
        Route::get('/analytics', [AnalyticsController::class,'index'])->middleware('can:management.reports.view')->name('analytics.index');
        Route::get('/admin/settings', [AdminController::class,'index'])->middleware('can:system.users.view')->name('readings.settings');
        Route::get('/audit', [AuditController::class,'index'])->middleware('can:system.users.view')->name('audit.index');
    });


    // app download routes
    Route::get('/downloads', [AppDownloadController::class, 'index'])->name('downloads.index');
    Route::get('/downloads/{filename}', [AppDownloadController::class, 'download'])
        ->where('filename', '.*\.apk')
        ->name('downloads.file');
    /**
     * DASHBOARD ROUTES
     */
    Route::prefix('dashboard')
        ->name('dashboard.')
        ->middleware(['auth', 'dashboard'])
        ->group(function () {

        Route::get('/overview', [DashboardController::class, 'index'])->middleware('can:dashboard.overview.view')->name('dashboard.index');
        Route::get('/supervisor', [DashboardController::class, 'supervisor'])->middleware('can:dashboard.supervisor.view')->name('supervisor.index');
        Route::get('/technical', [DashboardController::class, 'technical'])->middleware('can:dashboard.technical.view')->name('technical.index');
        Route::get('/performance', [PerformanceController::class, 'index'])->middleware('can:dashboard.performance.view')->name('performance.index');
    });

    /**
     * READINGS ROUTES
     */
    Route::prefix('readings')
        ->name('readings.')
        ->middleware(['auth', 'dashboard'])
        ->group(function () {

        /**
         * =====================================================
         * CSA MANAGEMENT
         * =====================================================
         */
        Route::prefix('csas')->name('csas.')->group(function () {

            /**
             * -------------------------------
             * CORE CRUD
             * -------------------------------
             */
            Route::get('/', [CsaController::class, 'index'])->middleware('can:readings.csas.view')->name('index');
            Route::get('/create', [CsaController::class, 'create'])->middleware('can:readings.csas.create')->name('create');
            Route::post('/', [CsaController::class, 'store'])->middleware('can:readings.csas.create')->name('store');

            // Registered before /{csa} so "bulk-assign" is not taken as a CSA id.
            Route::get('/bulk-assign', [CsaBulkAssignmentController::class, 'index'])->middleware('can:readings.csas.assign')->name('bulk-assign.index');
            Route::post('/bulk-assign', [CsaBulkAssignmentController::class, 'store'])->middleware('can:readings.csas.assign')->name('bulk-assign.store');

            Route::get('/{csa}', [CsaController::class, 'show'])->middleware('can:readings.csas.view')->name('show');
            Route::get('/{csa}/edit', [CsaController::class, 'edit'])->middleware('can:readings.csas.edit')->name('edit');
            Route::put('/{csa}', [CsaController::class, 'update'])->middleware('can:readings.csas.edit')->name('update');
            Route::delete('/{csa}', [CsaController::class, 'destroy'])->middleware('can:readings.csas.delete')->name('destroy');

            /**
             * -------------------------------
             * ASSIGNMENTS
             * -------------------------------
             */
            Route::get('/{csa}/assign', [CsaController::class, 'assign'])->middleware('can:readings.csas.assign')->name('assign');
            Route::post('/{csa}/assign', [CsaController::class, 'storeAssignment'])->middleware('can:readings.csas.assign')->name('assign.store');

            Route::get('/{csa}/readings', [CsaController::class, 'csaReadings'])->middleware('can:readings.csas.view')->name('readings');
            Route::get('/{csa}/accounts', [CsaController::class, 'assignedAccounts'])->middleware('can:readings.csas.view')->name('accounts');
            Route::get('/{csa}/accounts/pending/download', [CsaController::class, 'downloadPending'])->middleware('can:readings.csas.view')->name('accounts.pending.download');
        });


        /**
         * =====================================================
         * CUSTOMER ACCOUNTS MANAGEMENT
         * =====================================================
         */
        Route::prefix('accounts')->name('accounts.')->group(function () {

            /**
             * -------------------------------
             * CORE CRUD
             * -------------------------------
             */
            Route::get('/', [AccountsController::class, 'index'])->middleware('can:readings.accounts.view')->name('index');
            Route::get('/create', [AccountsController::class, 'create'])->middleware('can:readings.accounts.edit')->name('create');
            Route::post('/', [AccountsController::class, 'store'])->middleware('can:readings.accounts.edit')->name('store');

            // Before /{account}: links that only know the account number (field issues, balance sync items).
            Route::get('/number/{accountNumber}', [AccountsController::class, 'showByNumber'])->middleware('can:readings.accounts.view')->name('by-number');
            Route::get('/{account}', [AccountsController::class, 'show'])->middleware('can:readings.accounts.view')->name('show');
            Route::get('/{account}/edit', [AccountsController::class, 'edit'])->middleware('can:readings.accounts.edit')->name('edit');
            Route::put('/{account}', [AccountsController::class, 'update'])->middleware('can:readings.accounts.edit')->name('update');
            Route::delete('/{account}', [AccountsController::class, 'destroy'])->middleware('can:readings.accounts.edit')->name('destroy');
            
            Route::get('/{account}/export', [AccountsController::class, 'export'])->middleware('can:readings.accounts.view')->name('export');
            Route::get('/accounts/export/bulk', [AccountsController::class, 'exportExcel'])->middleware('can:readings.accounts.export')->name('export.excel');
            Route::post('/accounts/export/filtered', [AccountsController::class, 'downloadAccounts'])->middleware('can:readings.accounts.view')->name('export.filtered');
           
        });

        /**
         * =====================================================
         * READINGS MANAGEMENT
         * =====================================================
         */
        Route::prefix('meter-readings')->name('meter-readings.')->group(function () {

            /**
             * -------------------------------
             * CORE CRUD
             * -------------------------------
             */
            Route::get('/', [ReadingsController::class, 'index'])->middleware('can:readings.meter-readings.view')->name('index');
            Route::get('/{reading}', [ReadingsController::class, 'show'])->middleware('can:readings.meter-readings.view')->name('show');

            Route::post('/{reading}/re-read', [ReadingsController::class, 'requestReread'])->middleware('can:readings.meter-readings.review')->name('re-read');
            Route::get('/{reading}/re-read/complete', [ReadingsController::class, 'completeReread'])->middleware('can:readings.meter-readings.review')->name('re-read.complete');

            Route::get('/{reading}/technical/resolve', [ReadingsController::class, 'resolveReading'])->middleware('can:readings.meter-readings.review')->name('resolve');

            Route::get('/{reading}/export', [ReadingsController::class, 'export'])->middleware('can:readings.meter-readings.export')->name('export');
            Route::get('/export/bulk', [ReadingsController::class, 'exportExcel'])->middleware('can:readings.meter-readings.export')->name('export.excel');

            Route::post('/{reading}/verify', [ReadingVerificationController::class, 'verify'])->middleware('can:readings.meter-readings.verify')->name('verify');
           
        });

        /**
         * =====================================================
         * UNMETERED READINGS MANAGEMENT
         * =====================================================
         */
        Route::prefix('unmetered')->name('unmetered.')->group(function () {

            Route::get('/', [UnmeteredController::class, 'index'])->middleware('can:readings.unmetered.view')->name('index');
            Route::get('/unmetered/{unmetered}', [UnmeteredController::class, 'show'])->middleware('can:readings.unmetered.view')->name('show');
            Route::get('/export', [UnmeteredController::class, 'exportCsv'])->middleware('can:readings.unmetered.view')->name('export');

        });

        /**
         * =====================================================
         * FIELD ISSUES FOR CUSTOMER ACCOUNTS
         * =====================================================
         */
        Route::prefix('issues')
        ->name('issues.')
        ->controller(CustomerAccountIssueController::class)
        ->group(function () {

            // List
            Route::get('/', 'index')
                ->middleware('can:readings.issues.view')->name('index');

            // Export to Excel
            Route::get('/export', 'export')
                ->middleware('can:readings.issues.export')->name('export');

            // Update status
            Route::patch('/{customerAccountIssue}/status', 'updateStatus')
                ->middleware('can:readings.issues.update')->name('update-status');
        });


       /**
         * =====================================================
         * DISTRICT MANAGEMENT ROUTES
         * =====================================================
         */

        Route::prefix('districts')
            ->name('districts.')
            ->group(function () {
                // List
                Route::get('/', [DistrictController::class, 'index'])
                    ->middleware('can:readings.districts.view')->name('index');

                // Single district dashboard
                Route::get('/{district}', [DistrictController::class, 'show'])
                    ->middleware('can:readings.districts.view')->name('show');

                // CSV exports — kept before the show route is fine too, but explicit
                // sub-paths are unambiguous either way.
                Route::prefix('{district}/export')->name('export.')->group(function () {
                    Route::get('/pending',          [DistrictController::class, 'exportPending'])         ->middleware('can:readings.districts.view')->name('pending');
                    Route::get('/field-issues',     [DistrictController::class, 'exportFieldIssues'])     ->middleware('can:readings.districts.view')->name('field-issues');
                    Route::get('/flagged-accounts', [DistrictController::class, 'exportFlaggedAccounts']) ->middleware('can:readings.districts.view')->name('flagged-accounts');
                    Route::get('/flagged-readings', [DistrictController::class, 'exportFlaggedReadings']) ->middleware('can:readings.districts.view')->name('flagged-readings');
                });
            });

    });



    /**
     * MANAGEMENT ROUTES
     */
    Route::prefix('management')
        ->name('management.')
        ->middleware(['auth', 'dashboard'])
        ->group(function () {

        /**
         * =====================================================
         * ERP MANAGEMENT
         * =====================================================
         */
        Route::prefix('erp')->name('erp.')->group(function () {
            Route::get('/', [MonthlyTemplateController::class, 'index'])->middleware('can:management.erp.view')->name('index');
            Route::get('/imports', [MonthlyTemplateController::class, 'showImports'])->middleware('can:management.erp.view')->name('imports');
        });

        /**
         * =====================================================
         * BILLING CYCLES MANAGEMENT
         * =====================================================
         */
        Route::prefix('cycles')->name('cycles.')->group(function () {
            Route::get('/', [CyclesController::class, 'index'])->middleware('can:management.cycles.view')->name('index');
            Route::get('/create', [CyclesController::class, 'create'])->middleware('can:management.cycles.manage')->name('create');
            Route::post('/', [CyclesController::class, 'store'])->middleware('can:management.cycles.manage')->name('store');
            Route::get('/{billingCycle}', [CyclesController::class, 'show'])->middleware('can:management.cycles.view')->name('show');
            Route::get('/{billingCycle}/edit', [CyclesController::class, 'edit'])->middleware('can:management.cycles.manage')->name('edit');
            Route::put('/{billingCycle}', [CyclesController::class, 'update'])->middleware('can:management.cycles.manage')->name('update');
            Route::delete('/{billingCycle}', [CyclesController::class, 'destroy'])->middleware('can:management.cycles.manage')->name('destroy');
            
            // Additional actions
            Route::patch('/{billingCycle}/toggle-download', [CyclesController::class, 'toggleDownload'])->middleware('can:management.cycles.manage')->name('toggle-download');
            Route::patch('/{billingCycle}/toggle-upload', [CyclesController::class, 'toggleUpload'])->middleware('can:management.cycles.manage')->name('toggle-upload');
            Route::patch('/{billingCycle}/extend-deadline', [CyclesController::class, 'extendDeadline'])->middleware('can:management.cycles.manage')->name('extend-deadline');
            Route::patch('/{billingCycle}/update-status', [CyclesController::class, 'updateStatus'])->middleware('can:management.cycles.manage')->name('update-status');
            Route::patch('/{billingCycle}/quick-toggle', [CyclesController::class, 'quickToggle'])->middleware('can:management.cycles.manage')->name('quick-toggle');
        });

        /**
         * =====================================================
         *  ZONES MANAGEMENT
         * =====================================================
         */
        Route::prefix('zones')->name('zones.')->group(function () {
            Route::get('/', [ZoneController::class, 'index'])->middleware('can:management.zones.view')->name('index');
            Route::post('/', [ZoneController::class, 'store'])->middleware('can:management.zones.manage')->name('store');
            Route::put('/{zone}', [ZoneController::class, 'update'])->middleware('can:management.zones.manage')->name('update');
            Route::delete('/{zone}', [ZoneController::class, 'destroy'])->middleware('can:management.zones.delete')->name('delete');
            Route::post('/bulk-update', [ZoneController::class, 'bulkUpdate'])->middleware('can:management.zones.manage')->name('bulk-update');
            Route::post('/import', [ZoneController::class, 'import'])->middleware('can:management.zones.manage')->name('import');
            Route::get('/download-template', [ZoneController::class, 'downloadTemplate'])->middleware('can:management.zones.manage')->name('download-template');
        });

        /**
         * =====================================================
         *  ANALYTICS MANAGEMENT
         * =====================================================
         */
        Route::prefix('analytics')->name('analytics.')->group(function () {
            Route::get('/', [AnalyticsController::class, 'index'])->middleware('can:management.reports.view')->name('index');
        });


 

    });

    Route::prefix('management')
        ->name('management.')
        ->middleware(['auth', 'dashboard'])
        ->group(function () {

            Route::prefix('monthly-template')
            ->name('monthly-template.')
            ->group(function () {

                Route::get('/', [MonthlyTemplateController::class, 'index'])
                    ->middleware('can:management.erp.view')->name('index');

                Route::post('/upload', [MonthlyTemplateController::class, 'upload'])
                    ->middleware('can:management.erp.manage')->name('upload');

                Route::get('/status/{process}', [MonthlyTemplateController::class, 'status'])
                    ->middleware('can:management.erp.manage')->name('status');

                Route::get('/download/{billingCycle}', [MonthlyTemplateController::class, 'download'])
                    ->middleware('can:management.erp.manage')->name('download');

                Route::get('/export/{billingCycle}', [MonthlyTemplateController::class, 'exportExcel'])
                    ->middleware('can:management.erp.manage')->name('export');

            });

    });


    /**
     * IT/SYSTEMS ROUTES
     */
    Route::prefix('systems')
        ->name('systems.')
        ->middleware(['auth', 'dashboard'])
        ->group(function () {

        /**
         * =====================================================
         * USERS MANAGEMENT
         * =====================================================
         */
  
          Route::prefix('users')
            ->name('users.')
            ->controller(UsersController::class)
            ->group(function () {
                
                // Main listing page
                Route::get('/', 'index')->middleware('can:system.users.view')->name('index');
                
                // Store new user
                Route::post('/', 'store')->middleware('can:system.users.create')->name('store');
                
                // Update user
                Route::put('/{user}', 'update')->middleware('can:system.users.edit')->name('update');
                
                // Toggle user status (ACTIVE/SUSPENDED)
                Route::patch('/{user}/toggle-status', 'toggleStatus')->middleware('can:system.users.edit')->name('toggle-status');
                
                // Delete user
                Route::delete('/{user}', 'destroy')->middleware('can:system.users.delete')->name('destroy');
            });


      

        /**
         * =====================================================
         *  MRC DEFINITION MANAGEMENT
         * =====================================================
         */
        Route::prefix('mrc')->name('mrc.')->group(function () {
            Route::get('/', [MeterReadingCodeController::class, 'index'])->middleware('can:system.mrc.view')->name('index');
            Route::post('/', [MeterReadingCodeController::class, 'store'])->middleware('can:system.mrc.manage');
            Route::put('/{meterReadingCode}', [MeterReadingCodeController::class, 'update'])->middleware('can:system.mrc.manage');
            Route::delete('/{meterReadingCode}', [MeterReadingCodeController::class, 'destroy'])->middleware('can:system.mrc.delete');
            Route::post('/bulk-update', [MeterReadingCodeController::class, 'bulkUpdate'])->middleware('can:system.mrc.manage');
        });

        /**
         * =====================================================
         *  UTILITY MANAGEMENT
         * =====================================================
         */
        // Route::prefix('utility')->name('utility.')->group(function () {
        //     Route::get('/', [AnalyticsController::class, 'index'])->name('index');
        // });


        /**
         * =====================================================
         *  DEVICES MANAGEMENT
         * =====================================================
         */
        Route::prefix('devices')->name('devices.')->group(function () {
            Route::get('/', [DeviceController::class, 'index'])->middleware('can:system.devices.view')->name('index');
            Route::post('/', [DeviceController::class, 'store'])->middleware('can:system.devices.manage');
            Route::put('/{device}', [DeviceController::class, 'update'])->middleware('can:system.devices.manage');
            Route::delete('/{device}', [DeviceController::class, 'destroy'])->middleware('can:system.devices.manage');
            Route::post('/bulk-update', [DeviceController::class, 'bulkUpdate'])->middleware('can:system.devices.manage');
        });

        /**
         * =====================================================
         *  FLAGS MANAGEMENT
         * =====================================================
         */
        Route::prefix('flags')->name('flags.')->group(function () {
           // Flag routes
            Route::get('/', [FlagController::class, 'index'])->middleware('can:system.flags.view')->name('index');
            Route::post('/', [FlagController::class, 'store'])->middleware('can:system.flags.manage')->name('store');
            Route::put('/{flag}', [FlagController::class, 'update'])->middleware('can:system.flags.manage')->name('update');
            Route::delete('/{flag}', [FlagController::class, 'destroy'])->middleware('can:system.flags.manage')->name('destroy');
            Route::post('/bulk-update', [FlagController::class, 'bulkUpdate'])->middleware('can:system.flags.manage')->name('bulk-update');

            Route::post('/run-evaluation', [FlagController::class, 'runEvaluation'])->middleware('can:system.flags.manage')->name('evaluate');

            // Flag Rule routes
            Route::post('/rules', [FlagController::class, 'storeRule'])->middleware('can:system.flags.manage')->name('rule.store');
            Route::put('/rules/{flagRule}', [FlagController::class, 'updateRule'])->middleware('can:system.flags.manage')->name('rule.update');
            Route::delete('/rules/{flagRule}', [FlagController::class, 'destroyRule'])->middleware('can:system.flags.manage')->name('rule.destroy');

        });


        /**
         * =====================================================
         *  BALANCE SYNC MANAGEMENT
         * =====================================================
         */
        
        /**
         * ROLES & PERMISSIONS, MENU (system.roles.manage; ADMIN always holds it)
         */
        Route::prefix('roles')->name('roles.')->middleware('can:system.roles.manage')->group(function () {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::post('/', [RoleController::class, 'store'])->name('store');
            Route::get('/{role}', [RoleController::class, 'edit'])->name('edit');
            Route::put('/{role}', [RoleController::class, 'update'])->name('update');
            Route::put('/{role}/permissions', [RoleController::class, 'updatePermissions'])->name('permissions');
            Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('menu')->name('menu.')->middleware('can:system.roles.manage')->group(function () {
            Route::get('/', [MenuController::class, 'index'])->name('index');
            Route::post('/groups', [MenuController::class, 'storeGroup'])->name('groups.store');
            Route::put('/{menuItem}', [MenuController::class, 'update'])->name('update');
            Route::delete('/{menuItem}', [MenuController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('balance-sync')->name('balance-sync.')->group(function () {
            Route::post('/trigger', [BalanceSyncController::class, 'trigger'])->middleware('can:system.balance-sync.manage')->name('trigger');
            Route::post('/check-now', [BalanceSyncController::class, 'checkNow'])->middleware('can:system.balance-sync.manage')->name('check-now');
            Route::get('/', [BalanceSyncController::class, 'index'])->middleware('can:system.balance-sync.view')->name('index');
            Route::get('/{run}', [BalanceSyncController::class, 'show'])->middleware('can:system.balance-sync.view')->name('show');
            Route::get('/{run}/export', [BalanceSyncController::class, 'export'])->middleware('can:system.balance-sync.view')->name('export');
            Route::post('/{run}/pause', [BalanceSyncController::class, 'pause'])->middleware('can:system.balance-sync.manage')->name('pause');
            Route::post('/{run}/resume', [BalanceSyncController::class, 'resume'])->middleware('can:system.balance-sync.manage')->name('resume');
        });


 

    });




require __DIR__.'/auth.php';
