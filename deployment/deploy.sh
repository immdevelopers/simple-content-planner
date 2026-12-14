#!/usr/bin/env bash
set -Eeuo pipefail

site=scp.indonesiamitramedia.com
github_repo=immdevelopers/simple-content-planner
app=/www/wwwroot/$site
state=/var/lib/scp-cd
scheduler_state=$state/scheduler
repo=$state/source.git
upstream=/etc/scp-cd/upstream.conf
nginx=/www/server/nginx/sbin/nginx

exec 9>"$state/deploy.lock"
flock -n 9 || exit 0

github() {
    local endpoint=$1
    shift
    timeout 25s gh api "repos/$github_repo/$endpoint" "$@"
}

request=$(github deployments --method GET -f environment=production -f task=deploy -F per_page=10 \
    --jq 'map(select(.creator.login == "github-actions[bot]") |
              select((.payload | type) == "object") | select(.payload.scp_cd == 1)) |
           max_by(.id) // empty | [.id, .sha, .payload.quality_run_id] | @tsv')
if [[ -z "$request" ]]; then
    exit 0
fi
read -r deployment_id revision quality_run_id <<< "$request"
[[ "$deployment_id" =~ ^[0-9]+$ && "$revision" =~ ^[a-f0-9]{40}$ && "$quality_run_id" =~ ^[0-9]+$ ]]
image="scp-production:$revision"

active_port=$(sed -nE 's@^proxy_pass http://127\.0\.0\.1:([0-9]+);$@\1@p' "$upstream")
case "$active_port" in
    8188|3252) next_port=3251 ;;
    3251) next_port=3252 ;;
    *) printf 'Unexpected upstream in %s\n' "$upstream" >&2; exit 1 ;;
esac

active_release=$(docker inspect --type container \
    --format '{{.State.Running}} {{index .Config.Labels "org.opencontainers.image.revision"}}' \
    "scp-production-$active_port" 2>/dev/null || true)
old_container="scp-production-$active_port"
old_scheduler=$(docker inspect --format '{{range .Config.Env}}{{println .}}{{end}}' "$old_container" |
    sed -n 's/^SCP_SCHEDULER_SLOT=//p')
if [[ -f "$scheduler_state/active" ]]; then
    owner=$(cat "$scheduler_state/active")
else
    owner=''
fi
if [[ "$owner" != "$old_scheduler" ]]; then
    printf 'Proxy and release ownership disagree. Recover the compatible active slot before deploying.\n' >&2
    exit 1
fi
reported=$state/reported-success
if [[ "$active_release" == "true $revision" && -f "$reported" && $(cat "$reported") == "$deployment_id" ]]; then
    exit 0
fi

failure=$state/last-failure
if [[ -f "$failure" && $(cat "$failure") == "$deployment_id" ]]; then
    if (( $(date +%s) - $(stat -c %Y "$failure") < 300 )); then
        exit 0
    fi
fi

main_sha=$(github git/ref/heads/main --jq .object.sha)
if [[ "$revision" != "$main_sha" ]]; then
    exit 0
fi

workflow_id=$(github actions/workflows/scp-ci.yml --jq .id)
quality=$(github "actions/runs/$quality_run_id" --jq \
    '[.head_sha, .head_branch, .event, .status, .conclusion, .workflow_id, .head_repository.full_name] | @tsv')
expected_quality=$(printf '%s\tmain\tpush\tcompleted\tsuccess\t%s\t%s' "$revision" "$workflow_id" "$github_repo")
if [[ "$quality" != "$expected_quality" ]]; then
    printf 'Deployment %s has no successful Content Planner CI for %s\n' "$deployment_id" "$revision" >&2
    exit 1
fi

require_latest_main() {
    local latest
    latest=$(github git/ref/heads/main --jq .object.sha) || return
    if [[ "$latest" != "$revision" ]]; then
        printf 'Main advanced to %s before activating %s\n' "$latest" "$revision" >&2
        return 1
    fi
}

report_status() {
    local status=$1 description=$2
    github "deployments/$deployment_id/statuses" --method POST \
        -f "state=$status" -f "description=$description" -f "environment_url=https://$site" >/dev/null
}

report_success() {
    if report_status success 'Content Planner is healthy on the verified main commit.'; then
        printf '%s\n' "$deployment_id" > "$reported"
    fi
}

if [[ "$active_release" == "true $revision" ]]; then
    report_success
    exit 0
fi

candidate="scp-production-$next_port"
context=$(mktemp -d "$state/build.XXXXXXXX")
candidate_started=false
switch_pending=false
legacy_quiesced=false
legacy_retiring=false
scheduler_slot="$next_port:$revision"
release_scripts=$context/deployment
install -d -m 0775 -o 1001 -g 1001 "$scheduler_state"
touch "$scheduler_state/lock"
chmod 0664 "$scheduler_state/lock"
chown 1001:1001 "$scheduler_state/lock"

set_upstream() {
    local port=$1
    local next
    next=$(mktemp /etc/scp-cd/upstream.XXXXXXXX) || return
    printf 'proxy_pass http://127.0.0.1:%s;\n' "$port" > "$next" || return
    mv -f -- "$next" "$upstream"
}

reload_nginx() {
    "$nginx" -t && "$nginx" -s reload
}

cleanup() {
    local code=$?
    if (( code != 0 )); then
        printf '%s\n' "$deployment_id" > "$failure"
        printf 'Deployment failed for %s\n' "$revision" >&2
        if "$switch_pending"; then
            if ! can_restore_previous_upstream "$old_scheduler"; then
                printf 'Release ownership changed. Keep the candidate and recover forward.\n' >&2
                candidate_started=false
            elif restore_previous_slot && set_upstream "$active_port" && reload_nginx; then
                printf 'Restored upstream on port %s\n' "$active_port" >&2
            else
                printf 'Could not restore upstream. Leaving both containers available.\n' >&2
                candidate_started=false
            fi
        fi
        if "$candidate_started"; then
            docker rm -f "$candidate" >/dev/null || true
        fi
        if ! "$switch_pending" || can_restore_previous_upstream "$old_scheduler"; then
            docker image rm "$image" >/dev/null 2>&1 || true
        fi
        report_status failure 'Deployment failed. Check scp-cd.service on the production server.' || true
    fi
    rm -rf -- "$context"
}

restore_previous_slot() {
    if "$legacy_retiring"; then
        # Retirement can fail midway. Ensure the old coordinator is running again.
        docker update --restart unless-stopped "$old_container" >/dev/null || return 1
        if [[ $(docker inspect --format '{{.State.Running}}' "$old_container") == true ]]; then
            resume_legacy_scheduler "$old_container" || return 1
        else
            docker start "$old_container" >/dev/null || return 1
        fi
    elif "$legacy_quiesced"; then
        resume_legacy_scheduler "$old_container" || return 1
    fi
}
trap cleanup EXIT
trap 'exit 143' TERM
trap 'exit 130' INT

await_release() {
    local base=$1
    shift
    local attempt headers
    for ((attempt = 0; attempt < 15; attempt++)); do
        if headers=$(curl -fsS --max-time 5 -D - -o /dev/null "$@" "$base/up" 2>/dev/null) &&
            [[ $(awk 'tolower($1) == "x-scp-release:" {sub(/\r$/, "", $2); print $2}' <<< "$headers") == "$revision" ]]; then
            return 0
        fi
        sleep 2
    done
    printf 'Health check failed for %s at %s\n' "$revision" "$base" >&2
    return 1
}

check_login() {
    local base=$1
    shift
    local login assets asset
    login=$(curl -fsS --max-time 15 "$@" "$base/login") || return
    assets=$(grep -oE '/build/assets/[^"<>[:space:]?]+\.(css|js)' <<< "$login" | sort -u) || return
    if [[ "$assets" != *.css* || "$assets" != *.js* ]]; then
        printf 'Login page did not reference the built CSS and JavaScript\n' >&2
        return 1
    fi
    while IFS= read -r asset; do
        curl -fsS --max-time 10 -o /dev/null "$@" "$base$asset" || return
    done <<< "$assets"
}

timeout 35s git --git-dir="$repo" -c credential.helper= fetch --quiet --no-tags origin \
    +refs/heads/main:refs/heads/main
if [[ $(git --git-dir="$repo" rev-parse refs/heads/main) != "$revision" ]]; then
    printf 'Main advanced before build. Skipping %s\n' "$revision"
    exit 0
fi
report_status in_progress 'CI passed. Building and checking the production container.' || true
printf 'Building %s from verified GitHub deployment %s (CI run %s)\n' "$revision" "$deployment_id" "$quality_run_id"
git --git-dir="$repo" archive "$revision" | tar -x -C "$context"
source "$release_scripts/release-switch.sh"
if ! can_restore_previous_upstream "$old_scheduler"; then
    printf 'Proxy and release ownership disagree. Recover the compatible active slot before deploying.\n' >&2
    exit 1
fi
docker build --target production --label "org.opencontainers.image.revision=$revision" \
    --tag "$image" "$context"

if retired_image=$(docker inspect --type container --format '{{.Config.Image}}' "$candidate" 2>/dev/null); then
    docker rm -f "$candidate" >/dev/null
    if [[ "$retired_image" == scp-production:* && "$retired_image" != "$image" ]]; then
        docker image rm "$retired_image" >/dev/null || true
    fi
fi

docker run -d --name "$candidate" --restart unless-stopped --stop-timeout 70 \
    --publish "127.0.0.1:$next_port:8080" \
    --cap-drop ALL --security-opt no-new-privileges --log-driver local \
    --env "SCP_RELEASE=$revision" \
    --env "SCP_SCHEDULER_SLOT=$scheduler_slot" \
    --env "SCP_SCHEDULER_STATE=/run/scp-scheduler" \
    --mount "type=bind,src=$app/.env,dst=/app/.env,readonly" \
    --mount "type=bind,src=$app/storage/app,dst=/app/storage/app" \
    --mount "type=bind,src=$scheduler_state,dst=/run/scp-scheduler" \
    "$image" >/dev/null
candidate_started=true

local_url="http://127.0.0.1:$next_port"
local_headers=(-H "Host: $site" -H "X-Forwarded-Proto: https")
await_release "$local_url" "${local_headers[@]}"
require_latest_main
docker exec "$candidate" php artisan migrate --force --no-interaction
check_login "$local_url" "${local_headers[@]}"

require_latest_main

switch_pending=true
set_upstream "$next_port"
reload_nginx
origin_args=(--resolve "$site:443:127.0.0.1")
await_release "https://$site" "${origin_args[@]}"
check_login "https://$site" "${origin_args[@]}"
if [[ -z "$old_scheduler" && "$active_release" == true\ * ]]; then
    legacy_quiesced=true
    quiesce_legacy_scheduler "$old_container"
    legacy_retiring=true
    retire_legacy_slot "$old_container"
fi
activate_release_slot "$old_scheduler" "$scheduler_slot"
curl -fsS --max-time 10 -o /dev/null "${origin_args[@]}" "https://$site/"
if "$legacy_retiring"; then
    docker rm "$old_container" >/dev/null
fi
switch_pending=false

rm -f -- "$failure"
report_success
printf 'Deployed %s via %s on port %s\n' "$revision" "$candidate" "$next_port"
