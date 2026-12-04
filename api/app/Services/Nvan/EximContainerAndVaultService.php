<?php

namespace App\Services\Nvan;

use App\Models\Nvan\EximContainer;
use App\Models\Nvan\EximDocument;
use App\Models\Nvan\EximShipment;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class EximContainerAndVaultService
{
    public const VALID_ISO_SIZES = ['20FT_STD', '40FT_STD', '40FT_HC', '40FT_FLAT_RACK', '40FT_REEFER'];

    public const VALID_DOC_TYPES = ['SHIPPING_BILL', 'BILL_OF_LADING', 'E_SANCHIT', 'DELIVERY_ORDER', 'VGM_SLIP'];

    public function isValidIsoContainer(?string $containerNumber): bool
    {
        if ($containerNumber === null) {
            return false;
        }

        return (bool) preg_match('/^[A-Z]{4}[0-9]{7}$/', strtoupper(trim($containerNumber)));
    }

    /**
     * Register an ISO container on an EXIM shipment with Tare & Verified Gross Mass (VGM) validation.
     *
     * @param  array<string, mixed>  $payload
     */
    public function registerContainer(EximShipment $shipment, array $payload): EximContainer
    {
        $number = strtoupper(trim((string) ($payload['container_number'] ?? '')));
        if (!$this->isValidIsoContainer($number)) {
            throw new InvalidArgumentException('Invalid ISO-6346 container number format (expected 4 letters + 7 digits).');
        }

        $size = strtoupper(trim((string) ($payload['iso_size_type'] ?? '40FT_HC')));
        if (!in_array($size, self::VALID_ISO_SIZES, true)) {
            throw new InvalidArgumentException("Unsupported ISO container size/type: {$size}");
        }

        $tare = round((float) ($payload['tare_weight_kg'] ?? ($size === '20FT_STD' ? 2300.0 : 3800.0)), 2);
        $cargo = round((float) ($payload['cargo_weight_kg'] ?? 0.0), 2);
        $vgm = isset($payload['vgm_weight_kg']) ? round((float) $payload['vgm_weight_kg'], 2) : round($tare + $cargo, 2);

        if ($vgm < $tare) {
            throw new InvalidArgumentException('Verified Gross Mass (VGM) cannot be less than container tare weight.');
        }

        return EximContainer::query()->create([
            'company_uuid' => $payload['company_uuid'] ?? $shipment->company_uuid,
            'shipment_uuid' => $shipment->uuid,
            'container_number' => $number,
            'iso_size_type' => $size,
            'tare_weight_kg' => $tare,
            'cargo_weight_kg' => $cargo,
            'vgm_weight_kg' => $vgm,
            'vgm_slip_ref' => $payload['vgm_slip_ref'] ?? null,
            'reefer_temp_celsius' => isset($payload['reefer_temp_celsius']) ? round((float) $payload['reefer_temp_celsius'], 2) : null,
            'status' => 'IN_TRANSIT',
        ]);
    }

    /**
     * Verify dual Bottle Seal + Customs High-Security RFID Seal on container gate-in/out.
     */
    public function verifyDualSeals(
        EximContainer $container,
        string $bottleSeal,
        string $customsRfidSeal,
        bool $tamperDetected = false
    ): EximContainer {
        $bottle = strtoupper(trim($bottleSeal));
        $rfid = strtoupper(trim($customsRfidSeal));

        if ($bottle === '' || $rfid === '') {
            throw new InvalidArgumentException('Both bottle seal and Customs RFID seal numbers are required.');
        }

        $container->bottle_seal_number = $bottle;
        $container->customs_rfid_seal_number = $rfid;
        $container->seal_tamper_flag = $tamperDetected;
        $container->dual_seal_verified = !$tamperDetected;
        $container->seal_verified_at = CarbonImmutable::now();
        $container->status = $tamperDetected ? 'SEAL_TAMPER_HOLD' : 'SEAL_VERIFIED';
        $container->save();

        return $container;
    }

    /**
     * Store an EXIM shipping document (Shipping Bill, BL, e-Sanchit, Delivery Order, VGM Slip) in the vault.
     *
     * @param  array<string, mixed>  $payload
     */
    public function storeDocument(EximShipment $shipment, array $payload): EximDocument
    {
        $docType = strtoupper(trim((string) ($payload['document_type'] ?? '')));
        if (!in_array($docType, self::VALID_DOC_TYPES, true)) {
            throw new InvalidArgumentException("Unsupported EXIM document type: {$docType}");
        }

        return EximDocument::query()->create([
            'company_uuid' => $payload['company_uuid'] ?? $shipment->company_uuid,
            'shipment_uuid' => $shipment->uuid,
            'document_type' => $docType,
            'document_number' => trim((string) $payload['document_number']),
            'file_url' => trim((string) $payload['file_url']),
            'issued_by' => $payload['issued_by'] ?? null,
            'issued_at' => !empty($payload['issued_at']) ? CarbonImmutable::parse((string) $payload['issued_at']) : CarbonImmutable::now(),
            'client_downloadable' => (bool) ($payload['client_downloadable'] ?? true),
            'verified_by_customs' => (bool) ($payload['verified_by_customs'] ?? false),
        ]);
    }

    /**
     * Authorize exporter/importer client download from the EXIM digital document vault.
     *
     * @return array<string, mixed>
     */
    public function authorizeClientDownload(EximDocument $document): array
    {
        if (!$document->client_downloadable) {
            throw new InvalidArgumentException('Document is restricted from external client download.');
        }

        return [
            'document_public_id' => $document->public_id,
            'document_type' => $document->document_type,
            'document_number' => $document->document_number,
            'file_url' => $document->file_url,
            'verified_by_customs' => (bool) $document->verified_by_customs,
        ];
    }
}
