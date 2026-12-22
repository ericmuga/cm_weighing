<?php

use App\Http\Controllers\ButcheryController;
use App\Http\Controllers\GradingSettingsController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\QAController;
use App\Http\Controllers\SlaughterController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\KitchenReceiverController;
use Illuminate\Support\Facades\Route;
use Rap2hpoutre\LaravelLogViewer\LogViewerController;

/* -------------------------------- Start Logs ------------------------------------------------ */

Route::get('logs', [LogViewerController::class, 'index'])->middleware('auth');

/* -------------------------------- End Logs  ------------------------------------------------ */


/* -------------------------------- Start Auth ------------------------------------------------ */

Route::get('/', [LoginController::class, 'home'])->name('home');
Route::post('/', [LoginController::class, 'processLogin'])->name('process_login');
Route::get('/logout', [LoginController::class, 'logout'])->name('logout');

/* -------------------------------- End Auth ------------------------------------------------ */


/* -------------------------------- Start Slaughter ------------------------------------------------ */
Route::prefix('slaughter')->group(function () {
    Route::get('/dashboard', [SlaughterController::class, 'index'])->name('slaughter_dashboard');
    Route::get('/weigh', [SlaughterController::class, 'weigh'])->name('slaughter_weigh');
    Route::get('/offals', [SlaughterController::class, 'weighOffals'])->name('slaughter_weigh_offals');
    Route::post('/offals/save', [SlaughterController::class, 'saveOffalsWeights'])->name('offals_save');
    Route::post('/offals/update', [SlaughterController::class, 'updateOffals'])->name('offals_update');
    Route::post('/offals/archive', [SlaughterController::class, 'archiveOffals'])->name('offals_archive');
    Route::post('/offals/publish', [SlaughterController::class, 'publishOffals'])->name('offals_publish');
    Route::post('/edit', [SlaughterController::class, 'edit'])->name('slaughter_edit');
    Route::get('/weigh-data-ajax', [SlaughterController::class, 'loadWeighDataAjax']);
    Route::post('/weigh-save', [SlaughterController::class, 'saveWeighData'])->name('save_weigh');
    Route::get('/receipts/{filter?}', [SlaughterController::class, 'receipts'])->where('filter', 'today')->name('receipts');
    Route::post('/receipts/import', [SlaughterController::class, 'importReceipts'])->name('receipts_import');
    Route::get('/report/{filter?}', [SlaughterController::class, 'slaughterReport'])->where('filter', 'today')->name('slaughter_report');
    Route::get('/farmers-view', [SlaughterController::class, 'viewFarmersReport'])->name('farmers_view');
    Route::get('/offals-report/{filter?}', [SlaughterController::class, 'offalsReport'])->where('filter', 'today')->name('offals_report');
    Route::post('/report/summary', [SlaughterController::class, 'slaughterSummaryReport'])->name('slaughter_summary_report');
    Route::post('/offals-report/export', [SlaughterController::class, 'offalsReportExport'])->name('offals_report_export');
    Route::post('/offals-report/export-summary', [SlaughterController::class, 'offalsReportExportSummary'])->name('offals_report_export_summary');

    Route::get('/pending-etims', [SlaughterController::class, 'pendingEtimsData'])->name('pending_etims');
    Route::post('/update-pending-etims', [SlaughterController::class, 'updatePendingEtimsData'])->name('update_pending_etims');
    Route::post('/send-sms', [SlaughterController::class, 'sendSmsCurl'])->name('send_sms');
    Route::post('/update-sms-sent-status', [SlaughterController::class, 'updateSmsSentStatus'])->name('update_send_sms_status');
    Route::get('/farmers-view-data', [SlaughterController::class, 'farmersViewData'])->name('farmers_view_data');
});
/* -------------------------------- End Slaughter ------------------------------------------------ */


/* -------------------------------- Start QA ------------------------------------------------ */
Route::prefix('QA')->group(function () {
    Route::get('/dashboard', [QAController::class, 'index'])->name('qa_dashboard');
    Route::get('/grading', [QAController::class, 'grade'])->name('qa_grading');
    Route::get('/grading/v2', [QAController::class, 'gradeV2'])->name('qa_grading_v2');
    Route::post('update/grade', [QAController::class, 'updateGrading'])->name('qa_update_grading');
    Route::post('run/grading-classes', [QAController::class, 'runGradingClasses'])->name('run_grading_classes');
    Route::post('update/grade/v2', [QAController::class, 'updateGradingV2'])->name('qa_update_grading_v2');
    Route::post('grading/{id}/reopen', [QAController::class, 'reopenGrading'])->whereNumber('id')->name('qa_reopen_grading');
    Route::post('reports/qa-grading', [QAController::class, 'qaGradingReportExport'])->name('qa_grading_report_export');
    Route::post('reports/slaughter-grading', [QAController::class, 'slaughterGradingReportExport'])->name('slaughter_grading_report_export');
    // Access limited to GRADING_SETTINGS_USERS inside the controller
    Route::get('/settings/{page?}', [GradingSettingsController::class, 'index'])->where('page', 'beef|lamb')->name('qa_settings');
    Route::post('/settings/{page}', [GradingSettingsController::class, 'update'])->where('page', 'beef|lamb')->name('qa_settings_update');
});
/* -------------------------------- End Slaughter ------------------------------------------------ */

/* -------------------------------- Start Stocks ------------------------------------------------ */
Route::prefix('stock')->group(function () {
    Route::get('/', [StockController::class, 'dashboard'])->name('stocks_dashboard');
    Route::get('/transfers/issue', [StockController::class, 'transfersIssue'])->name('stock_transfers_issue');
    Route::get('/transfers/{transfer}/print', [StockController::class, 'printTransfer'])->name('print_transfer');
    Route::get('/transfers/receive', [StockController::class, 'transfersReceive'])->name('stock_transfers_receive');
    Route::post('/transfers/kitchen-receiver/verify', [StockController::class, 'verifyKitchenReceiver'])
        ->middleware('throttle:10,1')
        ->name('verify_kitchen_receiver');
    Route::post('/transfer/save', [StockController::class, 'saveTransfer'])->name('save_transfer');
    Route::post('/transfers/update', [StockController::class, 'transferUpdate'])->name('transfer_update');
    Route::get('/settings/kitchen-receivers', [KitchenReceiverController::class, 'index'])->name('kitchen_receivers');
    Route::post('/settings/kitchen-receivers', [KitchenReceiverController::class, 'store'])->name('kitchen_receivers_store');
    Route::put('/settings/kitchen-receivers/{receiver}', [KitchenReceiverController::class, 'update'])->name('kitchen_receivers_update');
    Route::delete('/settings/kitchen-receivers/{receiver}', [KitchenReceiverController::class, 'destroy'])->name('kitchen_receivers_destroy');
    Route::get('/records', [StockController::class, 'stockTake'])->name('stock_take');
    Route::post('/records/save', [StockController::class, 'stockUpdate'])->name('stock_update');
    Route::get('/idt/report', [StockController::class, 'idtLinesReport'])->name('idt_lines_report');
    Route::post('/idt/report/export', [StockController::class, 'idtLinesReportExport'])->name('idt_report_export');
    Route::get('/idt/report_summary', [StockController::class, 'idtSummaryReport'])->name('idt_summary_report');
    Route::post('/idt/report_summary/export', [StockController::class, 'idtSummaryReportExport'])->name('idt_summary_report_export');
});
/* -------------------------------- End Transfers ------------------------------------------------ */

/* -------------------------------- Scale Configs ------------------------------------------------ */
Route::prefix('scale')->group(function () {
    Route::get('/configs/{section}', [SlaughterController::class, 'scaleConfigs'])->name('scale_configs');
    Route::post('/update', [SlaughterController::class, 'updateScaleConfigs'])->name('update_scale_configs');
    Route::get('/comport-list', [SlaughterController::class, 'comportListApiService'])->name('comport_list');
    Route::get('/read', [SlaughterController::class, 'readScaleApiService'])->name('read_scale');
});
/* -------------------------------- End Scale Configs ------------------------------------------------ */

/* -------------------------------- Start Customers ------------------------------------------------ */
Route::prefix('customers')->group(function () {
    Route::get('/', [CustomerController::class, 'listCustomers'])->name('customers');
    Route::post('/create', [CustomerController::class, 'createCustomer'])->name('create_customer');
    Route::post('/update/{id}', [CustomerController::class, 'updateCustomer'])->name('update_customer');
});
/* -------------------------------- End Customers ------------------------------------------------ */

/* -------------------------------- Start Butchery ------------------------------------------------ */
Route::prefix('butchery')->group(function () {
    Route::get('/dashboard', [ButcheryController::class, 'dashboard'])->name('butchery_dashboard');
    Route::get('/scale2', [ButcheryController::class, 'scale2'])->name('butchery_scale2');
    Route::post('/scale2/save', [ButcheryController::class, 'scale2Save'])->name('butchery_scale2_save');
    Route::get('/scale3', [ButcheryController::class, 'scale3'])->name('butchery_scale_3');
    Route::post('/scale3/save', [ButcheryController::class, 'scale3Save'])->name('butchery_scale3_save');
    Route::post('/scale3/update', [ButcheryController::class, 'scale3Update'])->name('butchery_scale3_update');
    Route::get('deboning/report/{filter?}', [ButcheryController::class, 'deboningReport'])->name('deboning_report');
    Route::post('deboning/report/export', [ButcheryController::class, 'deboningReportExport'])->name('deboning_report_export');
    Route::post('deboning/report/export-summary', [ButcheryController::class, 'deboningReportExportSummary'])->name('deboning_report_export_summary');
});
/* -------------------------------- End Customers ------------------------------------------------ */
