#!/usr/bin/env bash

active_release_slot() {
    if [[ -f "$scheduler_state/active" ]]; then
        cat "$scheduler_state/active"
    fi
}

# Compare-and-swap under the scheduler lock so an old run finishes before activation.
activate_release_slot() (
    local previous=$1 target=$2 next
    [[ -n "$target" && "$previous" != "$target" ]] || return 1
    flock -x -w 60 8 || return 1
    [[ $(active_release_slot) == "$previous" ]] || return 1
    next=$(mktemp "$scheduler_state/active.XXXXXXXX") || return 1
    if ! { printf '%s\n' "$target" > "$next" && chmod 0644 "$next" && mv -f -- "$next" "$scheduler_state/active"; }; then
        rm -f -- "$next"
        return 1
    fi
) 8<>"$scheduler_state/lock"

# With automation holding the deploy lock, only the untouched previous slot can be restored.
can_restore_previous_upstream() {
    [[ $(active_release_slot) == "$1" ]]
}

quiesce_legacy_scheduler() {
    docker exec -i "$1" bash -s -- quiesce < "$release_scripts/legacy-scheduler.sh"
}

resume_legacy_scheduler() {
    docker exec -i "$1" bash -s -- resume < "$release_scripts/legacy-scheduler.sh"
}

retire_legacy_slot() {
    docker update --restart=no "$1" >/dev/null || return 1
    local status script
    script=$(cat "$release_scripts/legacy-scheduler.sh") || return 1
    docker exec -d "$1" bash -c "$script" legacy-scheduler retire || return 1
    status=$(timeout 40s docker wait "$1") || return 1
    # The baseline entrypoint maps a clean coordinator exit to status 1.
    [[ "$status" == 143 || "$status" == 1 ]]
}
