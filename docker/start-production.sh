#!/bin/bash
set -u

release=${SCP_RELEASE:-}
if [[ "$release" =~ ^[a-f0-9]{40}$ ]]; then
    state=${SCP_SCHEDULER_STATE:-}
    if [[ ! ${SCP_SCHEDULER_SLOT:-} =~ ^[[:digit:]]+:${release}$ || -z "$state" || ! -w "$state/lock" ]]; then
        printf 'Production release requires the current SCP deployment runner and its scheduler lock.\n' >&2
        exit 1
    fi
fi

frankenphp run --config /etc/frankenphp/Caddyfile --adapter caddyfile &
web_pid=$!

/usr/local/bin/run-scp-scheduler &
scheduler_pid=$!

stop_services() {
    kill -TERM "$web_pid" "$scheduler_pid" 2>/dev/null || true
    wait "$web_pid" "$scheduler_pid" 2>/dev/null || true
}

trap stop_services EXIT
trap 'exit 0' TERM INT

wait -n "$web_pid" "$scheduler_pid"
status=$?
if (( status == 0 )); then
    exit 1
fi
exit "$status"
