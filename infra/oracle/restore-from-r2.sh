#!/usr/bin/env bash
set -euo pipefail

# Single-command Disaster Recovery (<10 min RTO) restoring encrypted R2 dump into MySQL
STACK_DIR="${STACK_DIR:-/opt/nvan-fleetos}"
BACKUP_KEY="${1:?Usage: restore-from-r2.sh <fleetos-db-YYYYMMDD-HHMMSS.sql.gz.enc>}"
PASSPHRASE="${R2_BACKUP_PASSPHRASE:?Set R2_BACKUP_PASSPHRASE before running}"
R2_BUCKET="${R2_BACKUP_BUCKET:-s3://nvan-backups}"
R2_ENDPOINT="${R2_ENDPOINT_URL:?Set R2_ENDPOINT_URL before running}"
TMP_FILE="/tmp/${BACKUP_KEY}"

trap 'rm -f "${TMP_FILE}"' EXIT

aws s3 cp "${R2_BUCKET}/${BACKUP_KEY}" "${TMP_FILE}" --endpoint-url "${R2_ENDPOINT}"

openssl enc -d -aes-256-cbc -pbkdf2 -pass pass:"${PASSPHRASE}" -in "${TMP_FILE}" \
    | gunzip -c \
    | docker compose -f "${STACK_DIR}/docker-compose.yml" -f "${STACK_DIR}/docker-compose.oracle.yml" \
        exec -T database mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" fleetbase

echo "Restore complete from ${BACKUP_KEY}."
