<?php

namespace App\Services\Nvan;

use App\Models\Nvan\HsnCode;

class HsnMatcherService
{
    /**
     * Seed the local CBIC HSN database idempotently if empty.
     */
    public function ensureSeeded(): int
    {
        if (HsnCode::query()->exists()) {
            return HsnCode::query()->count();
        }

        $now = now();
        $rows = array_map(
            fn (array $row) => array_merge($row, [
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]),
            HsnCatalogDataset::allRows()
        );

        HsnCode::query()->insert($rows);

        return count($rows);
    }

    /**
     * Fuzzy-match a trade description or partial HSN code against the local CBIC catalog.
     *
     * @return array<int, array<string, mixed>>
     */
    public function match(string $query, int $limit = 5): array
    {
        $clean = trim($query);
        if ($clean === '') {
            return [];
        }

        $this->ensureSeeded();

        $catalog = HsnCode::query()->where('is_active', true)->get();
        $digitsOnly = preg_replace('/\D/', '', $clean);
        $tokens = $this->tokenize($clean);

        $scored = [];
        foreach ($catalog as $entry) {
            $score = $this->scoreEntry($clean, $digitsOnly, $tokens, $entry);
            if ($score > 0.15) {
                $scored[] = [
                    'hsn_code' => $entry->hsn_code,
                    'chapter' => $entry->chapter,
                    'description' => $entry->description,
                    'gst_rate' => $entry->gst_rate,
                    'risk_profile' => $entry->risk_profile,
                    'checklist_template_key' => $entry->checklist_template_key,
                    'confidence' => round(min(1.0, $score), 3),
                ];
            }
        }

        usort($scored, fn (array $a, array $b) => $b['confidence'] <=> $a['confidence']);

        return array_slice($scored, 0, max(1, $limit));
    }

    /**
     * Resolve risk profile & GST rate for any 2/4/6/8-digit HSN code using exact or chapter lookup.
     *
     * @return array{hsn_code: string, chapter: string, description: string, gst_rate: float, risk_profile: string, checklist_template_key: string}
     */
    public function resolveByCode(string $hsnCode): array
    {
        $this->ensureSeeded();
        $digits = preg_replace('/\D/', '', trim($hsnCode));
        $chapter = str_pad(substr($digits, 0, 2), 2, '0', STR_PAD_LEFT);

        $candidates = array_values(array_unique(array_filter([
            $digits,
            strlen($digits) >= 4 ? substr($digits, 0, 4) : null,
            $chapter,
        ])));

        foreach ($candidates as $candidate) {
            $found = HsnCode::query()->where('hsn_code', $candidate)->first();
            if ($found !== null) {
                return [
                    'hsn_code' => $digits !== '' ? $digits : $found->hsn_code,
                    'chapter' => $found->chapter,
                    'description' => $found->description,
                    'gst_rate' => $found->gst_rate,
                    'risk_profile' => $found->risk_profile,
                    'checklist_template_key' => $found->checklist_template_key,
                ];
            }
        }

        return [
            'hsn_code' => $digits !== '' ? $digits : '9965',
            'chapter' => $chapter,
            'description' => 'General freight consignment',
            'gst_rate' => 18.0,
            'risk_profile' => 'STANDARD_GENERAL',
            'checklist_template_key' => 'STANDARD_GENERAL',
        ];
    }

    /**
     * @param  array<int, string>  $tokens
     */
    protected function scoreEntry(string $rawQuery, string $digitsOnly, array $tokens, HsnCode $entry): float
    {
        if ($digitsOnly !== '') {
            if ($entry->hsn_code === $digitsOnly) {
                return 1.0;
            }
            if (strlen($digitsOnly) >= 4 && str_starts_with($digitsOnly, $entry->hsn_code) && strlen($entry->hsn_code) >= 4) {
                return 0.92;
            }
            if (strlen($digitsOnly) >= 2 && $entry->chapter === substr($digitsOnly, 0, 2) && strlen($entry->hsn_code) === 2) {
                return 0.78;
            }
        }

        $haystack = strtolower($entry->description . ' ' . ($entry->keywords ?? ''));
        $hayTokens = $this->tokenize($haystack);

        if ($tokens === [] || $hayTokens === []) {
            return 0.0;
        }

        $hits = 0.0;
        foreach ($tokens as $qt) {
            if (str_contains($haystack, $qt)) {
                $hits += 1.0;
                continue;
            }
            foreach ($hayTokens as $ht) {
                if (strlen($qt) >= 4 && strlen($ht) >= 4 && levenshtein($qt, $ht) <= 1) {
                    $hits += 0.75;
                    break;
                }
            }
        }

        $tokenScore = $hits / count($tokens);
        // Prefer 4-digit specific HSN codes over broad 2-digit chapter fallbacks on tie
        $specificityBoost = strlen($entry->hsn_code) >= 4 ? 0.08 : 0.0;

        similar_text(strtolower($rawQuery), strtolower($entry->description), $simPct);
        $combined = ($tokenScore * 0.85) + (($simPct / 100) * 0.15) + ($tokenScore > 0 ? $specificityBoost : 0.0);

        return $tokenScore > 0 ? $combined : 0.0;
    }

    /**
     * @return array<int, string>
     */
    protected function tokenize(string $text): array
    {
        $parts = preg_split('/[^a-z0-9]+/', strtolower($text)) ?: [];

        return array_values(array_unique(array_filter($parts, fn (string $t) => strlen($t) >= 2)));
    }
}
