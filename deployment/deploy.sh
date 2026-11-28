#!/usr/bin/env bash
set -Eeuo pipefail

site=scp.indonesiamitramedia.com
app=/www/wwwroot/$site
state=/var/lib/scp-cd
repo=$state/source.git
upstream=/etc/scp-cd/upstream.conf
nginx=/www/server/nginx/sbin/nginx

exec 9>"$state/deploy.lock"
flock -n 9 || exit 0

timeout 35s git --git-dir="$repo" -c credential.helper= fetch --quiet --no-tags origin \
    +refs/heads/main:refs/heads/main
revision=$(git --git-dir="$repo" rev-parse refs/heads/main)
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
if [[ "$active_release" == "true $revision" ]]; then
    exit 0
fi

failure=$state/last-failure
if [[ -f "$failure" && $(cat "$failure") == "$revision" ]]; then
    if (( $(date +%s) - $(stat -c %Y "$failure") < 300 )); then
        exit 0
    fi
fi

candidate="scp-production-$next_port"
context=$(mktemp -d "$state/build.XXXXXXXX")
candidate_started=false
switch_pending=false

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
        printf '%s\n' "$revision" > "$failure"
        printf 'Deployment failed for %s\n' "$revision" >&2
        if "$switch_pending"; then
            if set_upstream "$active_port" && reload_nginx; then
                printf 'Restored upstream on port %s\n' "$active_port" >&2
            else
                printf 'Could not restore upstream. Leaving both containers available.\n' >&2
                candidate_started=false
            fi
        fi
        if "$candidate_started"; then
            docker rm -f "$candidate" >/dev/null || true
        fi
        docker image rm "$image" >/dev/null 2>&1 || true
    fi
    rm -rf -- "$context"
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

printf 'Building %s from GitHub main\n' "$revision"
git --git-dir="$repo" archive "$revision" | tar -x -C "$context"
docker build --target tests --output type=cacheonly "$context"
docker build --target production --label "org.opencontainers.image.revision=$revision" \
    --tag "$image" "$context"

if retired_image=$(docker inspect --type container --format '{{.Config.Image}}' "$candidate" 2>/dev/null); then
    docker rm -f "$candidate" >/dev/null
    if [[ "$retired_image" == scp-production:* && "$retired_image" != "$image" ]]; then
        docker image rm "$retired_image" >/dev/null || true
    fi
fi

docker run -d --name "$candidate" --restart unless-stopped \
    --publish "127.0.0.1:$next_port:8080" \
    --cap-drop ALL --security-opt no-new-privileges --log-driver local \
    --env "SCP_RELEASE=$revision" \
    --mount "type=bind,src=$app/.env,dst=/app/.env,readonly" \
    --mount "type=bind,src=$app/storage/app,dst=/app/storage/app" \
    "$image" >/dev/null
candidate_started=true

local_url="http://127.0.0.1:$next_port"
local_headers=(-H "Host: $site" -H "X-Forwarded-Proto: https")
await_release "$local_url" "${local_headers[@]}"
docker exec "$candidate" php artisan migrate --force --no-interaction
check_login "$local_url" "${local_headers[@]}"

switch_pending=true
set_upstream "$next_port"
reload_nginx
origin_args=(--resolve "$site:443:127.0.0.1")
await_release "https://$site" "${origin_args[@]}"
check_login "https://$site" "${origin_args[@]}"
switch_pending=false

rm -f -- "$failure"
printf 'Deployed %s via %s on port %s\n' "$revision" "$candidate" "$next_port"
