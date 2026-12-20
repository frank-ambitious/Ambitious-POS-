#!/bin/sh
# Nightly backup. Cron: 0 2 * * * /path/to/pos/backup.sh   (needs ~/.my.cnf with DB credentials)
D=/var/backups/pos; mkdir -p "$D"
mysqldump --single-transaction --routines pos | gzip > "$D/pos_$(date +%F).sql.gz"
find "$D" -name 'pos_*.sql.gz' -mtime +14 -delete
# Restore: gunzip < pos_YYYY-MM-DD.sql.gz | mysql pos
