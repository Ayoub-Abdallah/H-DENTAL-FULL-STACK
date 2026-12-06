#!/usr/bin/env bash
# H Dental POS — exports the data of the development POS (Docker) for the Windows installer:
#   nexopos.sql   database dump
#   storage/      uploaded photos and documents (storage/app/public)
#   pos.env       configuration kept on the client PC (APP_KEY decrypts the saved keys: Gemini, shop link…)
# Usage: desktop/scripts/export-data.sh <output.zip>
set -euo pipefail
cd "$(dirname "$0")/../.."
out="${1:-pos-data.zip}"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

db_user="$(grep '^DB_USERNAME=' .env | cut -d= -f2-)"
db_pass="$(grep '^DB_PASSWORD=' .env | cut -d= -f2-)"
db_name="$(grep '^DB_DATABASE=' .env | cut -d= -f2-)"
docker exec -e MYSQL_PWD="$db_pass" nexopos_db mariadb-dump -u"$db_user" --single-transaction --routines \
  --default-character-set=utf8mb4 "$db_name" > "$work/nexopos.sql"

mkdir -p "$work/storage/app"
cp -r storage/app/public "$work/storage/app/public"

# Configuration without development-only values (database access is rewritten on the client PC).
grep -E '^(APP_NAME|APP_KEY|NS_ENV|MAIL_[A-Z_]+|TRANSLATOR_ENDPOINT)=' .env > "$work/pos.env"

rm -f "$out"
(cd "$work" && zip -qr - .) > "$out"
echo "Data pack: $out ($(du -h "$out" | cut -f1)), $(grep -c 'INSERT INTO' "$work/nexopos.sql") insert statements"
