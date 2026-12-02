<?php

namespace App\Services\Nvan;

class GstAndLrCalculatorService
{
    /**
     * Validate a 15-character Indian GSTIN.
     */
    public function isValidGstin(?string $gstin): bool
    {
        if ($gstin === null || $gstin === '') {
            return false;
        }

        return (bool) preg_match(
            '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',
            strtoupper(trim($gstin))
        );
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
     * Calculate CGST/SGST vs IGST split and GTA RCM payable freight totals.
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
     *   total_freight_amount: float
     * }
     */
    public function calculateFreightTax(
        float $taxableValue,
        float $gstRate = 5.0,
        ?string $consignorGstin = null,
        ?string $consigneeGstin = null,
        bool $isRcm = true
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

        // Under GTA Reverse Charge Mechanism (RCM), the recipient pays GST directly to Govt.
        $invoiceTotal = $isRcm ? $taxable : round($taxable + $totalGst, 2);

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
