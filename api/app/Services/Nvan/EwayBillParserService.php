<?php

namespace App\Services\Nvan;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

class EwayBillParserService
{
    public function __construct(
        private readonly GstAndLrCalculatorService $gstCalculator = new GstAndLrCalculatorService()
    ) {
    }

    /**
     * Parse an e-Way Bill from ERP JSON, NIC QR string, or PDF extracted text.
     *
     * @param  string|array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function parse(string|array $input, ?string $mode = null): array
    {
        if (is_array($input)) {
            return $this->normalizeErpJson($input, $mode ?? 'ERP_JSON');
        }

        $trimmed = trim($input);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Empty e-Way Bill payload.');
        }

        if ($trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            if (!is_array($decoded)) {
                throw new InvalidArgumentException('Invalid JSON e-Way Bill payload.');
            }

            return $this->normalizeErpJson($decoded, $mode ?? 'ERP_JSON');
        }

        if ($this->looksLikeQrPayload($trimmed)) {
            return $this->parseQrPayload($trimmed);
        }

        return $this->parsePdfText($trimmed);
    }

    /**
     * Parse signed NIC e-Way Bill QR payload (slash or pipe delimited).
     * Common formats:
     *   - "341234567890/24AAACC1206D1ZM/01-12-2026 10:30:00 AM"
     *   - "341234567890|24AAACC1206D1ZM|27AABCU9603R1ZM|382427|401302|7208|145000|GJ01AB1234|01/12/2026 10:30|04/12/2026 23:59"
     *
     * @return array<string, mixed>
     */
    protected function parseQrPayload(string $payload): array
    {
        $delimiter = str_contains($payload, '|') ? '|' : '/';
        $parts = array_values(array_filter(array_map('trim', explode($delimiter, $payload)), fn ($v) => $v !== ''));

        if (count($parts) >= 8 && preg_match('/^\d{12}$/', $parts[0])) {
            return $this->buildNormalizedRecord([
                'ewb_number' => $parts[0],
                'from_gstin' => strtoupper($parts[1]),
                'to_gstin' => strtoupper($parts[2]),
                'from_pincode' => $parts[3],
                'to_pincode' => $parts[4],
                'hsn_code' => $parts[5],
                'total_invoice_value' => (float) $parts[6],
                'vehicle_number' => $this->gstCalculator->normalizeVehicleNumber($parts[7]),
                'generated_at' => $this->parseDateTime($parts[8] ?? null),
                'valid_until' => $this->parseDateTime($parts[9] ?? null),
                'ingest_source' => 'QR',
                'raw_payload' => ['raw' => $payload],
            ]);
        }

        if (preg_match('/^(\d{12})\/([0-9A-Z]{15})\/(.+)$/i', $payload, $matches)) {
            return $this->buildNormalizedRecord([
                'ewb_number' => $matches[1],
                'from_gstin' => strtoupper($matches[2]),
                'generated_at' => $this->parseDateTime($matches[3]),
                'ingest_source' => 'QR',
                'raw_payload' => ['raw' => $payload],
            ]);
        }

        throw new InvalidArgumentException('Unrecognized e-Way Bill QR payload format.');
    }

    /**
     * Parse raw text extracted from an Indian NIC e-Way Bill PDF slip.
     *
     * @return array<string, mixed>
     */
    protected function parsePdfText(string $text): array
    {
        $ewbNumber = $this->extractMatch($text, '/e-?Way\s*Bill\s*No\.?\s*[:\-]?\s*(\d{12})/i');
        if ($ewbNumber === null) {
            throw new InvalidArgumentException('Could not locate 12-digit e-Way Bill number in text.');
        }

        preg_match_all('/\b[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]\b/', strtoupper($text), $gstins);
        preg_match_all('/\b[1-9][0-9]{5}\b/', $text, $pincodes);

        $fromGstin = $gstins[0][0] ?? null;
        $toGstin = $gstins[0][1] ?? null;
        $fromPin = $this->extractMatch($text, '/From\s*Pincode\s*[:\-]?\s*(\d{6})/i') ?? ($pincodes[0][0] ?? null);
        $toPin = $this->extractMatch($text, '/To\s*Pincode\s*[:\-]?\s*(\d{6})/i') ?? ($pincodes[0][1] ?? null);

        $generatedRaw = $this->extractMatch($text, '/Generated\s*Date\s*[:\-]?\s*([0-9\/\-]+\s+[0-9:]+(?:\s*[AP]M)?)/i');
        $validRaw = $this->extractMatch($text, '/Valid\s*Upto\s*[:\-]?\s*([0-9\/\-]+\s+[0-9:]+(?:\s*[AP]M)?)/i');
        $hsn = $this->extractMatch($text, '/HSN\s*(?:Code)?\s*[:\-]?\s*(\d{4,8})/i');
        $distance = (int) ($this->extractMatch($text, '/Approx\.?\s*Distance\s*[:\-]?\s*(\d+)\s*km/i') ?? 0);
        $vehicle = $this->extractMatch($text, '/Vehicle\s*No\.?\s*[:\-]?\s*([A-Z0-9\-]+)/i');
        $valueRaw = $this->extractMatch($text, '/(?:Total\s*Invoice\s*Value|Value\s*of\s*Goods)\s*[:\-]?\s*(?:INR|Rs\.?|₹)?\s*([\d,]+\.?\d*)/i');
        $desc = $this->extractMatch($text, '/Item\s*Description\s*[:\-]?\s*([^\r\n]+)/i');

        return $this->buildNormalizedRecord([
            'ewb_number' => $ewbNumber,
            'generated_at' => $this->parseDateTime($generatedRaw),
            'valid_until' => $this->parseDateTime($validRaw),
            'from_gstin' => $fromGstin,
            'to_gstin' => $toGstin,
            'from_pincode' => $fromPin,
            'to_pincode' => $toPin,
            'distance_km' => $distance,
            'hsn_code' => $hsn,
            'item_description' => $desc,
            'total_invoice_value' => $valueRaw ? (float) str_replace(',', '', $valueRaw) : 0.0,
            'vehicle_number' => $this->gstCalculator->normalizeVehicleNumber($vehicle),
            'ingest_source' => 'PDF_TEXT',
            'raw_payload' => ['raw' => $text],
        ]);
    }

    /**
     * Normalize Tally / Busy / SAP / NIC JSON formats.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeErpJson(array $data, string $source): array
    {
        $ewbNumber = (string) ($data['ewbNo'] ?? $data['ewayBillNo'] ?? $data['ewb_number'] ?? '');
        if (!preg_match('/^\d{12}$/', $ewbNumber)) {
            throw new InvalidArgumentException('ERP JSON missing valid 12-digit ewbNo / ewb_number.');
        }

        $firstItem = is_array($data['itemList'] ?? null) ? ($data['itemList'][0] ?? []) : [];
        $firstVehicle = is_array($data['VehiclListDetails'] ?? null) ? ($data['VehiclListDetails'][0] ?? []) : [];

        return $this->buildNormalizedRecord([
            'ewb_number' => $ewbNumber,
            'generated_at' => $this->parseDateTime($data['ewayBillDate'] ?? $data['ewbDate'] ?? $data['generated_at'] ?? null),
            'valid_until' => $this->parseDateTime($data['validUpto'] ?? $data['valid_until'] ?? null),
            'supply_type' => strtoupper((string) ($data['supplyType'] ?? $data['supply_type'] ?? 'OUTWARD')),
            'doc_number' => $data['docNo'] ?? $data['doc_number'] ?? null,
            'doc_date' => $this->parseDateOnly($data['docDate'] ?? $data['doc_date'] ?? null),
            'from_gstin' => $this->upperOrNull($data['fromGstin'] ?? $data['userGstin'] ?? $data['from_gstin'] ?? null),
            'from_pincode' => $this->strOrNull($data['fromPincode'] ?? $data['fromPinCode'] ?? $data['from_pincode'] ?? null),
            'to_gstin' => $this->upperOrNull($data['toGstin'] ?? $data['to_gstin'] ?? null),
            'to_pincode' => $this->strOrNull($data['toPincode'] ?? $data['toPinCode'] ?? $data['to_pincode'] ?? null),
            'distance_km' => (int) ($data['actualDist'] ?? $data['transDistance'] ?? $data['distance_km'] ?? 0),
            'hsn_code' => $this->strOrNull($firstItem['hsnCode'] ?? $data['hsnCode'] ?? $data['hsn_code'] ?? null),
            'item_description' => $this->strOrNull($firstItem['productDesc'] ?? $firstItem['productName'] ?? $data['item_description'] ?? null),
            'total_invoice_value' => (float) ($data['totInvValue'] ?? $data['totalValue'] ?? $data['total_invoice_value'] ?? 0),
            'vehicle_number' => $this->gstCalculator->normalizeVehicleNumber(
                $firstVehicle['vehicleNo'] ?? $data['vehicleNo'] ?? $data['vehicle_number'] ?? null
            ),
            'transporter_id' => $this->upperOrNull($data['transporterId'] ?? $data['transporter_id'] ?? null),
            'transporter_doc_no' => $this->strOrNull($data['transDocNo'] ?? $data['transporter_doc_no'] ?? null),
            'ingest_source' => $source,
            'raw_payload' => $data,
        ]);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function buildNormalizedRecord(array $fields): array
    {
        return array_merge([
            'ewb_number' => null,
            'generated_at' => null,
            'valid_until' => null,
            'supply_type' => 'OUTWARD',
            'doc_number' => null,
            'doc_date' => null,
            'from_gstin' => null,
            'from_pincode' => null,
            'to_gstin' => null,
            'to_pincode' => null,
            'distance_km' => 0,
            'hsn_code' => null,
            'item_description' => null,
            'total_invoice_value' => 0.0,
            'vehicle_number' => null,
            'transporter_id' => null,
            'transporter_doc_no' => null,
            'ingest_source' => 'MANUAL',
            'raw_payload' => null,
        ], $fields);
    }

    protected function looksLikeQrPayload(string $text): bool
    {
        return (bool) preg_match('/^\d{12}[\/|]/', $text);
    }

    protected function extractMatch(string $subject, string $pattern): ?string
    {
        if (preg_match($pattern, $subject, $matches) && isset($matches[1])) {
            return trim($matches[1]);
        }

        return null;
    }

    protected function parseDateTime(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);
        foreach (['d/m/Y h:i:s A', 'd/m/Y h:i A', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd-m-Y h:i:s A', 'd-m-Y H:i:s'] as $fmt) {
            try {
                return CarbonImmutable::createFromFormat($fmt, $trimmed, 'Asia/Kolkata')->toIso8601String();
            } catch (\Throwable) {
                // Try next Indian NIC format
            }
        }

        try {
            return CarbonImmutable::parse($trimmed, 'Asia/Kolkata')->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function parseDateOnly(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $fmt) {
            try {
                return CarbonImmutable::createFromFormat($fmt, $trimmed, 'Asia/Kolkata')->format('Y-m-d');
            } catch (\Throwable) {
                // Try next format
            }
        }

        return null;
    }

    protected function upperOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? strtoupper(trim($value)) : null;
    }

    protected function strOrNull(mixed $value): ?string
    {
        return $value !== null && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
