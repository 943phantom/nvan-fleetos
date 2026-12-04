#!/usr/bin/env bash
set -euo pipefail

# Zero-cost nightly MySQL backup -> gzip -> AES-256-CBC -> Cloudflare R2 upload
STACK_DIR="${STACK_DIR:-/opt/nvan-fleetos}"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
TMP_FILE="/tmp/fleetos-db-${STAMP}.sql.gz.enc"
PASSPHRASE="${R2_BACKUP_PASSPHRASE:?Set R2_BACKUP_PASSPHRASE before running}"
R2_BUCKET="${R2_BACKUP_BUCKET:-s3://nvan-backups}"
R2_ENDPOINT="${R2_ENDPOINT_URL:?Set R2_ENDPOINT_URL before running}"

trap 'rm -f "${TMP_FILE}"' EXIT

docker compose -f "${STACK_DIR}/docker-compose.yml" -f "${STACK_DIR}/docker-compose.oracle.yml" \
    exec -T database mysqldump --single-transaction --quick -uroot -p"${MYSQL_ROOT_PASSWORD}" fleetbase \
    | gzip -c \
    | openssl enc -aes-256-cbc -pbkdf2 -salt -pass pass:"${PASSPHRASE}" -out "${TMP_FILE}"

aws s3 cp "${TMP_FILE}" "${R2_BUCKET}/fleetos-db-${STAMP}.sql.gz.enc" --endpoint-url "${R2_ENDPOINT}"
echo "Backed up to ${R2_BUCKET}/fleetos-db-${STAMP}.sql.gz.enc"
