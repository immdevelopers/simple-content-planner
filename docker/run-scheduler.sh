#!/bin/bash
set -eu

if [[ -z ${SCP_SCHEDULER_SLOT:-} ]]; then
    exec php artisan schedule:work --no-interaction
fi

state=${SCP_SCHEDULER_STATE:-/app/storage/app/.scp-scheduler}
last=''
job=''

stop_scheduler() {
    if [[ -n "$job" ]]; then
        # Let the synchronous Laravel task release the shared promotion lock itself.
        wait "$job" || true
    fi
    exit 0
}

trap stop_scheduler TERM INT
while true; do
    minute=$(( $(date +%s) / 60 ))
    if [[ "$last" != "$minute" && $(cat "$state/active" 2>/dev/null || true) == "$SCP_SCHEDULER_SLOT" ]]; then
        # Take the same lock as promotion, through completion of synchronous commands.
        (
            flock -x 9 || exit 1
            if [[ $(cat "$state/active" 2>/dev/null || true) == "$SCP_SCHEDULER_SLOT" ]]; then
                php artisan schedule:run --no-interaction || true
            else
                exit 1
            fi
        ) 9<>"$state/lock" &
        job=$!
        if wait "$job"; then
            last=$minute
        fi
        job=''
    fi
    sleep 1
done
