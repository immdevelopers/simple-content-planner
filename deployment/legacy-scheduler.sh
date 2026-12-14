#!/usr/bin/env bash
set -euo pipefail

# The baseline entrypoint starts exactly one coordinator as a direct child of PID 1.
coordinators=()
read -r children < /proc/1/task/1/children || true
for pid in $children; do
    if command_line=$(tr '\0' ' ' < "/proc/$pid/cmdline"); then
        [[ "$command_line" == 'php artisan schedule:work --no-interaction ' ]] && coordinators+=("$pid")
    fi
done
[[ ${#coordinators[@]} == 1 ]]
pid=${coordinators[0]}

case "$1" in
    resume) kill -CONT "$pid" ;;
    retire)
        kill -TERM "$pid"
        kill -CONT "$pid"
        ;;
    quiesce)
        kill -STOP "$pid"
        # A stopped parent cannot reap completed children. Zombies no longer run jobs.
        deadline=$((SECONDS + 45))
        while ((SECONDS < deadline)); do
            running=false
            read -r children < "/proc/$pid/task/$pid/children" || true
            for child in $children; do
                if status=$(cat "/proc/$child/status" 2>/dev/null) && ! grep -q '^State:[[:space:]]*Z' <<< "$status"; then
                    running=true
                fi
            done
            if ! "$running"; then
                exit 0
            fi
            sleep 0.2
        done
        kill -CONT "$pid"
        exit 1
        ;;
    *) exit 2 ;;
esac
