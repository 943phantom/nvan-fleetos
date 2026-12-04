<?php

use App\Http\Controllers\Nvan\BrokerageAndParcelController;
use App\Http\Controllers\Nvan\ComplianceController;
use App\Http\Controllers\Nvan\EximController;
use App\Http\Controllers\Nvan\FleetOpsController;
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

        // 3.1 Vehicle & Equipment Master Registry + Compliance Alerts
        Route::get('/fleet/overview', [FleetOpsController::class, 'overview']);
        Route::get('/fleet/vehicles', [FleetOpsController::class, 'listVehicles']);
        Route::post('/fleet/vehicles', [FleetOpsController::class, 'createVehicle']);
        Route::patch('/fleet/vehicles/{id}', [FleetOpsController::class, 'updateVehicle']);
        Route::get('/fleet/compliance/alerts', [FleetOpsController::class, 'complianceAlerts']);

        // 3.2 Driver Roster, Safety Scores & Vernacular WhatsApp/SMS Dispatch
        Route::get('/fleet/drivers', [FleetOpsController::class, 'listDrivers']);
        Route::post('/fleet/drivers', [FleetOpsController::class, 'createDriver']);
        Route::post('/fleet/drivers/{id}/dispatch-message', [FleetOpsController::class, 'dispatchDriverMessage']);

        // 3.3 Real-Time Telematics Pings & Indian Industrial Hub Geofences
        Route::get('/fleet/geofences', [FleetOpsController::class, 'listGeofences']);
        Route::post('/fleet/geofences', [FleetOpsController::class, 'createGeofence']);
        Route::get('/fleet/telemetry/latest', [FleetOpsController::class, 'latestTelemetry']);
        Route::post('/fleet/telemetry/ping', [FleetOpsController::class, 'ingestTelemetryPing']);

        // 3.4 Trip Financials, Driver Advance Ledgers & Diesel Mileage Audit
        Route::get('/fleet/trips', [FleetOpsController::class, 'listTrips']);
        Route::post('/fleet/trips', [FleetOpsController::class, 'createTrip']);
        Route::get('/fleet/trips/{id}', [FleetOpsController::class, 'showTrip']);
        Route::post('/fleet/trips/{id}/ledger', [FleetOpsController::class, 'addTripLedgerEntry']);
        Route::post('/fleet/trips/{id}/audit-settle', [FleetOpsController::class, 'auditAndSettleTrip']);

        // 4.1 - 4.4 Market Truck Brokerage, Two-Leg Margin Ledger, LHC & POD Lock
        Route::get('/brokerage/overview', [BrokerageAndParcelController::class, 'overview']);
        Route::get('/brokerage/brokers', [BrokerageAndParcelController::class, 'listBrokers']);
        Route::post('/brokerage/brokers', [BrokerageAndParcelController::class, 'createBroker']);
        Route::post('/brokerage/brokers/{id}/status', [BrokerageAndParcelController::class, 'updateBrokerStatus']);
        Route::get('/brokerage/indents', [BrokerageAndParcelController::class, 'listIndents']);
        Route::post('/brokerage/indents', [BrokerageAndParcelController::class, 'createIndent']);
        Route::post('/brokerage/indents/{id}/swap-vehicle', [BrokerageAndParcelController::class, 'swapVehicle']);
        Route::post('/brokerage/indents/{id}/cancel', [BrokerageAndParcelController::class, 'cancelIndent']);
        Route::post('/brokerage/indents/{id}/lhc', [BrokerageAndParcelController::class, 'generateLhc']);
        Route::post('/brokerage/indents/{id}/settlements', [BrokerageAndParcelController::class, 'recordSettlement']);
        Route::post('/brokerage/indents/{id}/dispute-pod', [BrokerageAndParcelController::class, 'disputePod']);
        Route::post('/brokerage/indents/{id}/approve-pod', [BrokerageAndParcelController::class, 'approvePod']);

        // 4.5 LTL Parcel Counter & Cross-Dock Hub Operations
        Route::get('/parcels', [BrokerageAndParcelController::class, 'listParcels']);
        Route::post('/parcels', [BrokerageAndParcelController::class, 'createParcel']);
        Route::post('/parcels/{id}/sort', [BrokerageAndParcelController::class, 'sortParcel']);
        Route::post('/parcels/{id}/uninterline', [BrokerageAndParcelController::class, 'uninterlineParcel']);
        Route::post('/parcels/{id}/exception', [BrokerageAndParcelController::class, 'markParcelException']);
        Route::post('/parcels/{id}/deliver', [BrokerageAndParcelController::class, 'deliverParcel']);
        Route::post('/parcels/interline', [BrokerageAndParcelController::class, 'interlineParcels']);

        // 5.1 - 5.5 Multimodal EXIM Ocean Freight, AIS, Berthing, Demurrage & Vault (FastExim)
        Route::get('/exim/overview', [EximController::class, 'overview']);
        Route::get('/exim/shipments', [EximController::class, 'listShipments']);
        Route::post('/exim/shipments', [EximController::class, 'createShipment']);
        Route::post('/exim/shipments/{id}/ais-poll', [EximController::class, 'pollAis']);
        Route::post('/exim/ports/berthing-lineup', [EximController::class, 'parseBerthingLineup']);
        Route::post('/exim/shipments/{id}/milestone', [EximController::class, 'updateMilestone']);
        Route::get('/exim/shipments/{id}/demurrage', [EximController::class, 'demurrageStatus']);
        Route::post('/exim/shipments/{id}/jit-trailer', [EximController::class, 'dispatchJitTrailer']);
        Route::post('/exim/shipments/{id}/containers', [EximController::class, 'addContainer']);
        Route::post('/exim/containers/{id}/verify-seals', [EximController::class, 'verifySeals']);
        Route::post('/exim/shipments/{id}/documents', [EximController::class, 'uploadDocument']);
        Route::get('/exim/documents/{id}/download', [EximController::class, 'downloadDocument']);
    });
