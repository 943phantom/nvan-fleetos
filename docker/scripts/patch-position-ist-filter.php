<?php

declare(strict_types=1);

$target = $argv[1] ?? '/fleetbase/api/vendor/fleetbase/fleetops-api/server/src/Http/Filter/PositionFilter.php';

if (!is_file($target)) {
    fwrite(STDERR, "PositionFilter not found at: {$target}\n");
    exit(1);
}

$src = file_get_contents($target);
if ($src === false) {
    fwrite(STDERR, "Failed to read: {$target}\n");
    exit(1);
}

if (str_contains($src, "Asia/Kolkata")) {
    echo "PositionFilter already patched for IST.\n";
    exit(0);
}

$normalized = str_replace("\r\n", "\n", $src);

$needle = <<<'PHP'
    public function createdAt($createdAt)
    {
        $createdAt = Utils::dateRange($createdAt);

        if (is_array($createdAt)) {
            $this->builder->whereBetween('created_at', $createdAt);
        } else {
            $this->builder->whereDate('created_at', $createdAt);
        }
    }
PHP;

$replacement = <<<'PHP'
    public function createdAt($createdAt)
    {
        $tz = 'Asia/Kolkata';

        if (is_string($createdAt) && str_contains($createdAt, ',')) {
            $parts = array_map('trim', explode(',', $createdAt, 2));
            $startRaw = $parts[0] ?? '';
            $endRaw = $parts[1] ?? $startRaw;

            if ($startRaw !== '' && $endRaw !== '') {
                $start = \Carbon\Carbon::parse($startRaw, $tz);
                if (!str_contains($startRaw, ':')) {
                    $start = $start->startOfDay();
                }

                $end = \Carbon\Carbon::parse($endRaw, $tz);
                if (!str_contains($endRaw, ':')) {
                    $end = $end->endOfDay();
                }

                $this->builder->whereBetween('created_at', [$start->utc(), $end->utc()]);
                return;
            }
        }

        if (is_string($createdAt) && trim($createdAt) !== '' && !str_contains($createdAt, ':')) {
            $day = \Carbon\Carbon::parse(trim($createdAt), $tz);
            $this->builder->whereBetween('created_at', [
                $day->copy()->startOfDay()->utc(),
                $day->copy()->endOfDay()->utc(),
            ]);
            return;
        }

        $createdAt = Utils::dateRange($createdAt);

        if (is_array($createdAt)) {
            $this->builder->whereBetween('created_at', $createdAt);
        } else {
            $this->builder->whereDate('created_at', $createdAt);
        }
    }
PHP;

$count = 0;
$updated = str_replace($needle, $replacement, $normalized, $count);
if ($count < 1) {
    fwrite(STDERR, "createdAt method not found in: {$target}\n");
    exit(1);
}

if (file_put_contents($target, $updated) === false) {
    fwrite(STDERR, "Failed to write: {$target}\n");
    exit(1);
}

echo "Patched IST (Asia/Kolkata) createdAt filter in: {$target}\n";
