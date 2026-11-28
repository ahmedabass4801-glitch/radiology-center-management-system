#!/usr/bin/env bash
# Ubuntu version of reset_db.bat: deletes the "clinic" database and recreates it from scratch.
set -e
cd "$(dirname "$0")/.."

echo "WARNING: this will DELETE the whole 'clinic' database and recreate it empty."
read -r -p "Type YES to continue: " ANS
[ "$ANS" = "YES" ] || { echo "Cancelled. Nothing was deleted."; exit 0; }

sudo -u postgres psql -v ON_ERROR_STOP=1 \
  -c "DROP DATABASE IF EXISTS clinic WITH (FORCE);" \
  -c "DROP USER IF EXISTS clinic_app;"
sudo -u postgres psql -v ON_ERROR_STOP=1 -f database/create_db.sql

export PGPASSWORD='CHANGE_ME_DB_PASSWORD'
psql -h 127.0.0.1 -U clinic_app -d clinic -v ON_ERROR_STOP=1 -f database/schema.sql
php bin/sync_catalog.php

echo "Done. The database was recreated from scratch."
