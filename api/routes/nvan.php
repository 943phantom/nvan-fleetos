<?php

use App\Http\Controllers\Nvan\BrokerageAndParcelController;
use App\Http\Controllers\Nvan\ComplianceController;
use App\Http\Controllers\Nvan\CustomerPortalController;
use App\Http\Controllers\Nvan\DriverDeviceController;
use App\Http\Controllers\Nvan\DriverLoginLinkController;
use App\Http\Controllers\Nvan\EnterpriseHardeningController;
use App\Http\Controllers\Nvan\EximController;
use App\Http\Controllers\Nvan\ExternalGpsFeedController;
use App\Http\Controllers\Nvan\FleetOpsController;
use App\Http\Controllers\Nvan\OrderPositionRetentionController;
use App\Http\Controllers\Nvan\PartnerTrackingController;
use App\Http\Controllers\Nvan\PodController;
use App\Http\Controllers\Nvan\SaasController;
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

        // Per-trip GPS position retention controls (Keep past 15d / Delete now)
        Route::get('/orders/{id}/position-retention', [OrderPositionRetentionController::class, 'show']);
        Route::post('/orders/{id}/toggle-keep-positions', [OrderPositionRetentionController::class, 'toggleKeep']);
        Route::delete('/orders/{id}/positions', [OrderPositionRetentionController::class, 'destroyPositions']);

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
        Route::get('/fleet/driver-controls', [DriverDeviceController::class, 'index']);
        Route::post('/fleet/driver-controls/{driverUuid}/logout-device', [DriverDeviceController::class, 'logoutDevice']);
        Route::post('/fleet/driver-controls/{driverUuid}/reset-pin', [DriverDeviceController::class, 'resetPin']);
        Route::post('/fleet/driver-controls/{driverUuid}/location-sharing', [DriverDeviceController::class, 'toggleLocationSharing']);
        Route::post('/fleet/driver-controls/{driverUuid}/device-location-sharing', [DriverDeviceController::class, 'toggleDeviceLocationSharing']);
        Route::post('/drivers/{driverUuid}/login-link', [DriverLoginLinkController::class, 'create']);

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

        // 6.1 - 6.4 Native Unified e-POD Link Management & Vision AI Archival
        Route::get('/pods/overview', [PodController::class, 'overview']);
        Route::get('/pods', [PodController::class, 'listPods']);
        Route::post('/pods/links', [PodController::class, 'createPodLink']);

        // 7.1 - 7.4 Multi-Tenant SaaS, Tiering, Custom Domains, Setup Wizard & RBAC
        Route::get('/saas/overview', [SaasController::class, 'overview']);
        Route::get('/saas/tiers', [SaasController::class, 'tiers']);
        Route::get('/saas/tenants', [SaasController::class, 'listTenants']);
        Route::post('/saas/tenants', [SaasController::class, 'createTenant']);
        Route::post('/saas/tenants/{id}/tier', [SaasController::class, 'upgradeTier']);
        Route::post('/saas/tenants/{id}/domain', [SaasController::class, 'bindDomain']);
        Route::post('/saas/tenants/{id}/wizard', [SaasController::class, 'runWizard']);
        Route::post('/saas/tenants/{id}/roles', [SaasController::class, 'assignRole']);
        Route::post('/saas/roles/{id}/check', [SaasController::class, 'checkPermission']);

        // 8.2 Multi-Channel Customer Notification Dispatcher
        Route::get('/notifications', [CustomerPortalController::class, 'listNotifications']);
        Route::post('/notifications/dispatch', [CustomerPortalController::class, 'sendNotification']);

        // 10.1 - 10.4 Immutable Audit Ledger, DR R2 Backup Manifest & System Diagnostics
        Route::get('/security/audit-logs', [EnterpriseHardeningController::class, 'listAuditLogs']);
        Route::post('/security/audit-logs', [EnterpriseHardeningController::class, 'appendAuditLog']);
        Route::post('/security/audit-logs/verify', [EnterpriseHardeningController::class, 'verifyAuditChain']);
        Route::post('/system/backup-manifest', [EnterpriseHardeningController::class, 'backupManifest']);
        Route::get('/system/diagnostics', [EnterpriseHardeningController::class, 'diagnostics']);

        // Scoped Partner / Vehicle GPS Tracking Tokens (Portable GPS Mode)
        Route::get('/partner-tokens', [PartnerTrackingController::class, 'index']);
        Route::post('/partner-tokens', [PartnerTrackingController::class, 'store']);
        Route::post('/partner-tokens/{id}/revoke', [PartnerTrackingController::class, 'revoke']);
        Route::delete('/partner-tokens/{id}', [PartnerTrackingController::class, 'destroy']);

        // Inbound External GPS API Feed Connectors (External Vendor / FleetOS Partner -> FleetOS)
        Route::get('/external-gps-feeds', [ExternalGpsFeedController::class, 'index']);
        Route::post('/external-gps-feeds', [ExternalGpsFeedController::class, 'store']);
        Route::post('/external-gps-feeds/{id}/sync', [ExternalGpsFeedController::class, 'sync']);
        Route::post('/external-gps-feeds/{id}/toggle', [ExternalGpsFeedController::class, 'toggle']);
        Route::delete('/external-gps-feeds/{id}', [ExternalGpsFeedController::class, 'destroy']);
    });

// 8.1, 8.3 & 9.2 Public Customer Tracking Portal, Case Studies & Showcase ROI Calculator
Route::prefix('int/v1/nvan/public')
    ->middleware(['api'])
    ->group(function () {
        Route::get('/track/{trackingCode}', [CustomerPortalController::class, 'trackPublic']);
        Route::get('/roi-estimate', [CustomerPortalController::class, 'roiEstimate']);
        Route::get('/case-studies', [EnterpriseHardeningController::class, 'gtmPlaybook']);
    });

// 6.1 Zero-Install Driver e-POD Shell (token-authenticated public short-link API)
Route::prefix('int/v1/nvan/pod')
    ->middleware(['api'])
    ->group(function () {
        Route::get('/{token}', [PodController::class, 'showPublicPod']);
        Route::post('/{token}/submit', [PodController::class, 'submitPublicPod']);
    });

// Multi-device driver sessions, Location PIN & office remote controls
Route::prefix('v1/nvan/driver')
    ->middleware(['api', 'auth:sanctum'])
    ->group(function () {
        Route::post('/device-register', [DriverDeviceController::class, 'registerDevice']);
        Route::get('/device-status', [DriverDeviceController::class, 'deviceStatus']);
        Route::post('/verify-location-pin', [DriverDeviceController::class, 'verifyPin']);
        Route::post('/enable-location', [DriverDeviceController::class, 'enableLocation']);
        Route::post('/device-track', [DriverDeviceController::class, 'trackDevice']);
    });

// Scoped Partner / Vehicle GPS Tracking Feed & Embeddable Map (token-authenticated)
Route::prefix('v1/partner-track')
    ->middleware(['api', 'throttle:60,1'])
    ->group(function () {
        Route::get('/vehicles', [PartnerTrackingController::class, 'vehicles']);
        Route::get('/vehicles/{vehicleId}', [PartnerTrackingController::class, 'showVehicle']);
        Route::get('/embed', [PartnerTrackingController::class, 'embed']);
    });

// Single-use WhatsApp Driver Login Links (public redirector + atomic token consumer)
Route::get('/driver-join/{token}', [DriverLoginLinkController::class, 'redirectPage']);
Route::prefix('v1/nvan/driver-join')
    ->middleware(['api', 'throttle:20,1'])
    ->group(function () {
        Route::post('/consume', [DriverLoginLinkController::class, 'consume']);
    });
