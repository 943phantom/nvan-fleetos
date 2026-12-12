<?php

declare(strict_types=1);

$target = $argv[1] ?? '/fleetbase/api/vendor/fleetbase/fleetops-api/server/src/Http/Controllers/Internal/v1/PlaceController.php';

if (!is_file($target)) {
    fwrite(STDERR, "PlaceController not found at: {$target}\n");
    exit(1);
}

$src = file_get_contents($target);
if ($src === false) {
    fwrite(STDERR, "Failed to read: {$target}\n");
    exit(1);
}

if (str_contains($src, 'function normalizePlaceLocation(')) {
    echo "PlaceController already patched.\n";
    exit(0);
}

$useTarget = "use Fleetbase\\FleetOps\\Support\\PlaceSearch;\n";
$useRepl = $useTarget
    . "use Fleetbase\\FleetOps\\Support\\Geocoding;\n"
    . "use Fleetbase\\LaravelMysqlSpatial\\Types\\Point as SpatialPoint;\n";

if (!str_contains($src, $useTarget)) {
    fwrite(STDERR, "Expected import not found in PlaceController.php\n");
    exit(1);
}

$src = str_replace($useTarget, $useRepl, $src);

$methodTarget = "    /**\n     * Handle post save transactions.\n     */";
if (!str_contains($src, $methodTarget)) {
    fwrite(STDERR, "Expected method anchor not found in PlaceController.php\n");
    exit(1);
}

$patch = <<<'PHP'
    /**
     * Normalize Place location coordinates to floats (or geocode address) for create/update.
     */
    protected function normalizePlaceLocation(Request $request, bool $requireLocation)
    {
        $isNested = is_array($request->input('place'));
        $data = $isNested ? $request->input('place') : $request->all();

        $loc = $data['location'] ?? null;
        $hasValidLocation = false;
        if ($loc instanceof SpatialPoint) {
            $hasValidLocation = true;
        } elseif (
            is_array($loc)
            && !empty($loc['coordinates'])
            && is_array($loc['coordinates'])
            && count($loc['coordinates']) >= 2
            && is_numeric($loc['coordinates'][0])
            && is_numeric($loc['coordinates'][1])
        ) {
            $data['location'] = [
                'type' => $loc['type'] ?? 'Point',
                'coordinates' => [(float) $loc['coordinates'][0], (float) $loc['coordinates'][1]],
            ];
            $hasValidLocation = true;
        }

        if (!$hasValidLocation) {
            $lat = $data['latitude'] ?? $request->input('latitude');
            $lng = $data['longitude'] ?? $request->input('longitude');

            if ($lat !== null && $lat !== '' && $lng !== null && $lng !== '' && is_numeric($lat) && is_numeric($lng)) {
                $data['location'] = [
                    'type' => 'Point',
                    'coordinates' => [(float) $lng, (float) $lat],
                ];
                $hasValidLocation = true;
            }
        }

        if (!$hasValidLocation) {
            $parts = array_filter([
                $data['street1'] ?? null,
                $data['street2'] ?? null,
                $data['city'] ?? null,
                $data['province'] ?? null,
                $data['postal_code'] ?? null,
                $data['country'] ?? null,
            ], fn ($v) => is_string($v) && trim($v) !== '');

            $query = trim(implode(', ', array_unique($parts)));
            if ($requireLocation && $query === '' && !empty($data['name']) && is_string($data['name'])) {
                $query = trim($data['name']);
            }

            if ($query !== '') {
                try {
                    $found = Geocoding::lookupAddress($query)->first();
                    if ($found && method_exists($found, 'getCoordinates') && ($coords = $found->getCoordinates())) {
                        $data['location'] = [
                            'type' => 'Point',
                            'coordinates' => [(float) $coords->getLongitude(), (float) $coords->getLatitude()],
                        ];
                        if (empty($data['city']) && method_exists($found, 'getLocality') && $found->getLocality()) {
                            $data['city'] = $found->getLocality();
                        }
                        if (empty($data['postal_code']) && method_exists($found, 'getPostalCode') && $found->getPostalCode()) {
                            $data['postal_code'] = $found->getPostalCode();
                        }
                        if (empty($data['country']) && method_exists($found, 'getCountry') && $found->getCountry()) {
                            $data['country'] = $found->getCountry()->getCode();
                        }
                        $hasValidLocation = true;
                    }
                } catch (\Throwable $e) {
                    // Fall through to error handling below when required
                }
            }
        }

        if ($requireLocation && !$hasValidLocation) {
            return response()->error('Unable to determine coordinates for this address. Please select a suggestion from the dropdown or pin it on the map.', 422);
        }

        if ($isNested) {
            $request->merge(['place' => $data]);
        } else {
            $request->merge($data);
        }

        return null;
    }

    /**
     * Ensure location Point is populated with float coordinates (or geocoded address) before creating a Place.
     */
    public function createRecord(Request $request)
    {
        if ($error = $this->normalizePlaceLocation($request, true)) {
            return $error;
        }

        return parent::createRecord($request);
    }

    /**
     * Ensure location Point coordinates are cast to floats (or geocoded if needed) before updating a Place.
     */
    public function updateRecord(Request $request, string $id)
    {
        if ($error = $this->normalizePlaceLocation($request, false)) {
            return $error;
        }

        return parent::updateRecord($request, $id);
    }

PHP;

$src = str_replace($methodTarget, $patch . "\n" . $methodTarget, $src);

if (file_put_contents($target, $src) === false) {
    fwrite(STDERR, "Failed to write patched file: {$target}\n");
    exit(1);
}

echo "Patched PlaceController createRecord/updateRecord successfully.\n";
