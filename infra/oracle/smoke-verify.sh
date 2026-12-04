#!/usr/bin/env bash
set -euo pipefail

BASE_URL="${1:-https://fleetos.9er.me}"

echo "Verifying FleetOS live endpoints at ${BASE_URL}..."
curl -fsS -I "${BASE_URL}/" | head -n 1
curl -fsS "${BASE_URL}/health" >/dev/null
curl -fsS "${BASE_URL}/int/v1/nvan/public/case-studies" >/dev/null

status=$(curl -s -o /dev/null -w "%{http_code}" "${BASE_URL}/int/v1/nvan/system/diagnostics")
if [ "${status}" != "401" ]; then
    echo "Expected 401 on unauthenticated diagnostics endpoint, got ${status}" >&2
    exit 1
fi

echo "All FleetOS live smoke checks passed."
