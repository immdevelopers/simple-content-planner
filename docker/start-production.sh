#!/bin/bash
set -u

frankenphp run --config /etc/frankenphp/Caddyfile --adapter caddyfile &
web_pid=$!

php artisan schedule:work --no-interaction &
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
