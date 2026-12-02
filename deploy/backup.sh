#!/usr/bin/env bash
# Beyan gece yedeği: veritabanı dökümü + kanıt klasörü. 14 gün saklanır.
# Geri yükleme: README > Yedekten geri dönüş.
set -euo pipefail

BACKUP_DIR=/var/backups/beyan
KEEP_DAYS=14
STAMP="$(date +%Y%m%d-%H%M%S)"
TARGET="$BACKUP_DIR/$STAMP"

umask 077
mkdir -p "$TARGET"

# --single-transaction: InnoDB için kilitsiz tutarlı döküm. --triggers: koruma kuralları da yedeklensin.
mariadb-dump --single-transaction --routines --triggers --default-character-set=utf8mb4 beyan \
  | gzip -9 > "$TARGET/beyan.sql.gz"
tar -C /var/lib/beyan -czf "$TARGET/evidence.tar.gz" evidence

( cd "$TARGET" && sha256sum beyan.sql.gz evidence.tar.gz > SHA256SUMS )

find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +
echo "Yedek alındı: $TARGET ($(du -sh "$TARGET" | cut -f1))"
