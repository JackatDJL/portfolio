#!/bin/bash

cd /var/www/html || exit 1

/usr/bin/flock -s -F /var/www/html/storage/logs/content-sync-control.log.lock \
    /bin/bash -o pipefail -c 'php artisan portfolio:content-sync 2>&1 | tee -a /var/www/html/storage/logs/content-sync-control.log >/dev/null'
sync_status=$?

# The sync trims this log as it writes. Boot PHP a second time only when the log is
# still above ContentSyncControl::MAX_LOG_BYTES, not on every five-minute tick.
compact_status=0
log_bytes=$(stat -c %s /var/www/html/storage/logs/content-sync-control.log 2>/dev/null || echo 0)
if [ "$log_bytes" -gt 1048576 ]; then
    php artisan portfolio:content-sync:compact-log >/dev/null 2>&1
    compact_status=$?
fi

if [ "$sync_status" -ne 0 ]; then
    exit "$sync_status"
fi

exit "$compact_status"
