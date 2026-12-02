<?php

namespace App\Services\Nvan;

class GstAndLrCalculatorService
{
    private const GSTIN_CHARSET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /**
     * Official Indian GST State & UT codes (01-38, 97 Other Territory, 99 Centre Jurisdiction).
     *
     * @var array<int, string>
     */
    private const VALID_STATE_CODES = [
        '01', '02', '03', '04', '05', '06', '07', '08', '09', '10',
        '11', '12', '13', '14', '15', '16', '17', '18', '19', '20',
        '21', '22', '23', '24', '25', '26', '27', '28', '29', '30',
        '31', '32', '33', '34', '35', '36', '37', '38', '97', '99',
    ];

    /**
     * Validate a 15-character Indian GSTIN (format, official state code, and Mod-36 checksum).
     */
    public function isValidGstin(?string $gstin): bool
    {
        if ($gstin === null || $gstin === '') {
            return false;
        }

        $clean = strtoupper(trim($gstin));
        if (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $clean)) {
            return false;
        }

        if (!in_array(substr($clean, 0, 2), self::VALID_STATE_CODES, true)) {
            return false;
        }

        return $this->computeGstinChecksumChar(substr($clean, 0, 14)) === $clean[14];
    }

    /**
     * Compute the 15th Base-36 Mod-36 GSTIN check character for a 14-character prefix.
     */
    public function computeGstinChecksumChar(string $prefix14): string
    {
        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $codePoint = strpos(self::GSTIN_CHARSET, $prefix14[$i]);
            $factor = ($i % 2 === 0) ? 1 : 2;
            $product = $codePoint * $factor;
            $sum += intdiv($product, 36) + ($product % 36);
        }

        $remainder = $sum % 36;
        $checkCode = (36 - $remainder) % 36;

        return self::GSTIN_CHARSET[$checkCode];
    }

    /**
     * Normalize an Indian vehicle registration number (e.g. "gj-01 ab 1234" -> "GJ01AB1234").
     */
    public function normalizeVehicleNumber(?string $vehicleNumber): ?string
    {
        if ($vehicleNumber === null) {
            return null;
        }

        $normalized = preg_replace('/[^A-Z0-9]/', '', strtoupper($vehicleNumber));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Validate standard Indian commercial vehicle registration format.
     */
    public function isValidVehicleNumber(?string $vehicleNumber): bool
    {
        $normalized = $this->normalizeVehicleNumber($vehicleNumber);
        if ($normalized === null) {
            return false;
        }

        return (bool) preg_match('/^[A-Z]{2}[0-9]{1,2}[A-Z]{0,3}[0-9]{4}$/', $normalized);
    }

    /**
     * Calculate CGST/SGST vs IGST split, GTA RCM freight totals, and advance/balance settlement.
     *
     * @return array{
     *   taxable_value: float,
     *   gst_rate: float,
     *   is_interstate: bool,
     *   is_rcm: bool,
     *   cgst_amount: float,
     *   sgst_amount: float,
     *   igst_amount: float,
     *   total_gst_amount: float,
     *   total_freight_amount: float,
     *   advance_paid: float,
     *   balance_payable: float
     * }
     */
    public function calculateFreightTax(
        float $taxableValue,
        float $gstRate = 5.0,
        ?string $consignorGstin = null,
        ?string $consigneeGstin = null,
        bool $isRcm = true,
        float $advancePaid = 0.0
    ): array {
        $taxable = round(max(0.0, $taxableValue), 2);
        $rate = round(max(0.0, $gstRate), 2);
        $totalGst = round($taxable * ($rate / 100), 2);
        $interstate = $this->isInterstateSupply($consignorGstin, $consigneeGstin);

        $cgst = 0.0;
        $sgst = 0.0;
        $igst = 0.0;

        if ($interstate) {
            $igst = $totalGst;
        } else {
            $cgst = round($totalGst / 2, 2);
            $sgst = round($totalGst - $cgst, 2);
        }

        $invoiceTotal = $isRcm ? $taxable : round($taxable + $totalGst, 2);
        $advance = round(max(0.0, $advancePaid), 2);
        $balance = round(max(0.0, $invoiceTotal - $advance), 2);

        return [
            'taxable_value' => $taxable,
            'gst_rate' => $rate,
            'is_interstate' => $interstate,
            'is_rcm' => $isRcm,
            'cgst_amount' => $cgst,
            'sgst_amount' => $sgst,
            'igst_amount' => $igst,
            'total_gst_amount' => $totalGst,
            'total_freight_amount' => $invoiceTotal,
            'advance_paid' => $advance,
            'balance_payable' => $balance,
        ];
    }

    /**
     * Determine whether supply is interstate using the 2-digit GSTIN state prefix.
     */
    public function isInterstateSupply(?string $fromGstin, ?string $toGstin): bool
    {
        $fromState = $this->extractStateCode($fromGstin);
        $toState = $this->extractStateCode($toGstin);

        if ($fromState === null || $toState === null) {
            return false;
        }

        return $fromState !== $toState;
    }

    /**
     * Extract 2-digit state code from GSTIN.
     */
    public function extractStateCode(?string $gstin): ?string
    {
        if (!$this->isValidGstin($gstin)) {
            return null;
        }

        return substr(strtoupper(trim((string) $gstin)), 0, 2);
    }
}
