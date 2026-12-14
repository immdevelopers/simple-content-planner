#!/bin/bash
# Run inside an isolated production container. The clock and Artisan command are substitutes.
set -euo pipefail
export SCP_SCHEDULER_STATE
SCP_SCHEDULER_STATE=$(mktemp -d)
state=$SCP_SCHEDULER_STATE
old=''
candidate=''
trap 'kill $old $candidate 2>/dev/null || true; wait 2>/dev/null || true; rm -rf -- "$state"' EXIT
mkdir "$state/bin"
export PATH="$state/bin:$PATH"

cat > "$state/bin/date" <<'SH'
#!/bin/bash
cat "$SCP_SCHEDULER_STATE/seconds"
SH
cat > "$state/bin/php" <<'SH'
#!/bin/bash
printf '%s %s %s\n' "$SCP_SCHEDULER_SLOT" "$(date +%s)" "$*" >> "$SCP_SCHEDULER_STATE/calls"
SH
chmod 755 "$state/bin/date" "$state/bin/php"
touch "$state/calls" "$state/lock"
echo 60 > "$state/seconds"

select_slot() (
    flock -x 9
    echo "$1" > "$state/next"
    mv "$state/next" "$state/active"
) 9<>"$state/lock"

tick() {
    local seconds=$1
    local slot=$2
    echo "$seconds" > "$state/next-seconds"
    mv "$state/next-seconds" "$state/seconds"
    for attempt in {1..8}; do
        if grep -q "^$slot $seconds artisan schedule:run --no-interaction$" "$state/calls"; then
            sleep 1
            [[ $(grep -c " $seconds " "$state/calls") == 1 ]]
            return
        fi
        sleep 1
    done
    cat "$state/calls" >&2
    return 1
}

select_slot old
SCP_SCHEDULER_SLOT=old /usr/local/bin/run-scp-scheduler &
old=$!
SCP_SCHEDULER_SLOT=candidate /usr/local/bin/run-scp-scheduler &
candidate=$!
tick 60 old
tick 120 old       # Candidate migrations/checks failed, ownership stays on old.
select_slot candidate
tick 180 candidate
select_slot old
tick 240 old       # Application rollback hands jobs back to the previous slot.
echo 'Scheduler ownership passed for failed activation, promotion and rollback.'
