<?php

declare(strict_types=1);

$files = array_slice($argv, 1);
if (empty($files)) {
    $files = [
        '/fleetbase/api/vendor/fleetbase/core-api/src/Traits/HasApiModelBehavior.php',
        '/fleetbase/api/vendor/fleetbase/core-api/src/Traits/HasApiModelCache.php',
    ];
}

$needle = <<<'PHP'
        // Clamp limit
        if ($limit !== -1) {
            $limit = max(1, min($limit, 100));
        }
PHP;

$replacement = <<<'PHP'
        // Clamp limit (allow up to 4000 points for GPS positions history)
        if ($limit !== -1) {
            $maxLimit = $this->getTable() === 'positions' ? 4000 : 100;
            $limit    = max(1, min($limit, $maxLimit));
        }
PHP;

foreach ($files as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "Target file not found: {$file}\n");
        exit(1);
    }

    $src = file_get_contents($file);
    if ($src === false) {
        fwrite(STDERR, "Failed to read: {$file}\n");
        exit(1);
    }

    if (str_contains($src, "\$this->getTable() === 'positions' ? 4000 : 100")) {
        echo "Already patched: {$file}\n";
        continue;
    }

    $normalized = str_replace("\r\n", "\n", $src);
    $count = 0;
    $updated = str_replace($needle, $replacement, $normalized, $count);
    if ($count < 1) {
        fwrite(STDERR, "Clamp limit block not found in: {$file}\n");
        exit(1);
    }

    if (file_put_contents($file, $updated) === false) {
        fwrite(STDERR, "Failed to write: {$file}\n");
        exit(1);
    }

    echo "Patched position limit (4000) in: {$file} ({$count} occurrence(s))\n";
}
