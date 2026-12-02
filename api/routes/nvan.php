<?php

use App\Http\Controllers\Nvan\ComplianceController;
use Illuminate\Support\Facades\Route;

Route::prefix('int/v1/nvan')
    ->middleware(['api', 'auth:sanctum'])
    ->group(function () {
        // 2.4 HSN Smart Matcher & Dynamic Checklists
        Route::get('/hsn/search', [ComplianceController::class, 'searchHsn']);
        Route::get('/hsn/checklist-template/{hsnCode}', [ComplianceController::class, 'checklistTemplate']);

        // 2.1 Indian Lorry Receipts (LR / Bilty) & GST/RCM Calculator
        Route::get('/lorry-receipts', [ComplianceController::class, 'listLorryReceipts']);
        Route::post('/lorry-receipts', [ComplianceController::class, 'createLorryReceipt']);
        Route::get('/lorry-receipts/{id}', [ComplianceController::class, 'showLorryReceipt']);

        // 2.2 & 2.3 e-Way Bill Multi-Mode Ingest, Expiry Guard & 8h Extension
        Route::post('/eway-bills/parse', [ComplianceController::class, 'parseEwayBill']);
        Route::get('/eway-bills/alerts', [ComplianceController::class, 'ewayBillAlerts']);
        Route::get('/eway-bills', [ComplianceController::class, 'listEwayBills']);
        Route::post('/eway-bills', [ComplianceController::class, 'createEwayBill']);
        Route::post('/eway-bills/{id}/extend', [ComplianceController::class, 'extendEwayBill']);

        // 2.5 Trip Safety Checklists & Mandatory Gate-Out Enforcer
        Route::post('/checklists/generate', [ComplianceController::class, 'generateChecklist']);
        Route::post('/checklists/{id}/verify', [ComplianceController::class, 'verifyChecklist']);
        Route::get('/orders/{orderUuid}/dispatch-gate', [ComplianceController::class, 'dispatchGate']);
        Route::post('/orders/{orderUuid}/dispatch-gate/enforce', [ComplianceController::class, 'enforceOrderDispatch']);
    });
