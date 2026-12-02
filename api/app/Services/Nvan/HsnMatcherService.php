<?php

namespace App\Services\Nvan;

use App\Models\Nvan\HsnCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HsnMatcherService
{
    /**
     * Seed the full local CBIC HSN + SAC database idempotently using chunked batch inserts.
     */
    public function ensureSeeded(): int
    {
        $existing = HsnCode::query()->count();
        if ($existing > 0) {
            return $existing;
        }

        $now = now()->format('Y-m-d H:i:s');
        $all = HsnCatalogDataset::allRows();

        DB::transaction(function () use ($all, $now) {
            foreach (array_chunk($all, 1000) as $chunk) {
                $batch = array_map(
                    fn (array $row) => array_merge($row, [
                        'is_active' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]),
                    $chunk
                );
                DB::table('nvan_hsn_codes')->insert($batch);
            }
        });

        return count($all);
    }

    /**
     * Fuzzy-match a trade description or partial HSN code against the 17,000+ CBIC catalog.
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

        $digitsOnly = preg_replace('/\D/', '', $clean);
        $tokens = $this->tokenize($clean);
        $candidates = $this->fetchCandidates($digitsOnly, $tokens);

        $scored = [];
        foreach ($candidates as $entry) {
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

        usort($scored, function (array $a, array $b): int {
            $cmp = $b['confidence'] <=> $a['confidence'];

            return $cmp !== 0 ? $cmp : strcmp($a['hsn_code'], $b['hsn_code']);
        });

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
            strlen($digits) >= 6 ? substr($digits, 0, 6) : null,
            strlen($digits) >= 4 ? substr($digits, 0, 4) : null,
            $chapter,
        ])));

        foreach ($candidates as $candidate) {
            $found = HsnCode::query()->where('hsn_code', $candidate)->first();
            if ($found === null && strlen($candidate) >= 4) {
                $found = HsnCode::query()
                    ->where('hsn_code', 'like', $candidate . '%')
                    ->orderBy('hsn_code')
                    ->first();
            }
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
     * Pre-filter candidate rows from MySQL using indexed prefix/LIKE queries, with broad fuzzy fallback for typos.
     *
     * @param  array<int, string>  $tokens
     * @return Collection<int, HsnCode>
     */
    protected function fetchCandidates(string $digitsOnly, array $tokens): Collection
    {
        $query = HsnCode::query()->where('is_active', true);

        if ($digitsOnly !== '') {
            $prefix2 = substr($digitsOnly, 0, 2);
            $prefix4 = strlen($digitsOnly) >= 4 ? substr($digitsOnly, 0, 4) : $prefix2;
            $prefix6 = strlen($digitsOnly) >= 6 ? substr($digitsOnly, 0, 6) : $prefix4;

            return $query->where(function ($q) use ($digitsOnly, $prefix6, $prefix4, $prefix2) {
                $q->where('hsn_code', 'like', $digitsOnly . '%')
                    ->orWhere('hsn_code', $prefix6)
                    ->orWhere('hsn_code', $prefix4)
                    ->orWhere('hsn_code', $prefix2);
            })->limit(150)->get();
        }

        if ($tokens !== []) {
            $exact = (clone $query)->where(function ($q) use ($tokens) {
                foreach ($tokens as $tok) {
                    $q->orWhere('description', 'like', '%' . $tok . '%')
                        ->orWhere('keywords', 'like', '%' . $tok . '%');
                }
            })->limit(300)->get();

            if ($exact->isNotEmpty()) {
                return $exact;
            }

            // Typo fallback: match first 3-char stems & 4-digit headings so Levenshtein still catches typos
            $stems = (clone $query)->where(function ($q) use ($tokens) {
                $q->whereRaw('LENGTH(hsn_code) <= 4');
                foreach ($tokens as $tok) {
                    if (strlen($tok) >= 3) {
                        $stem = substr($tok, 0, 3);
                        $q->orWhere('description', 'like', '%' . $stem . '%')
                            ->orWhere('keywords', 'like', '%' . $stem . '%');
                    }
                }
            })->limit(400)->get();

            return $stems;
        }

        return collect();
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
        // Prefer concise 4-digit core headings over 8-digit sub-items when scores tie
        $specificityBoost = strlen($entry->hsn_code) === 4 ? 0.12 : (strlen($entry->hsn_code) > 4 ? 0.06 : 0.0);

        similar_text(strtolower($rawQuery), strtolower($entry->description), $simPct);
        $combined = ($tokenScore * 0.80) + (($simPct / 100) * 0.12) + ($tokenScore > 0 ? $specificityBoost : 0.0);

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
