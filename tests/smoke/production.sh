#!/usr/bin/env bash
set -euo pipefail

image=${1:?Pass the production image tag}
revision=0123456789abcdef0123456789abcdef01234567
if rejected=$(timeout 20s docker run --rm --network none --env "SCP_RELEASE=$revision" "$image" 2>&1); then
    echo 'Production image accepted an old deployment runner without scheduler ownership.' >&2
    exit 1
fi
grep -Fx 'Production release requires the current SCP deployment runner and its scheduler lock.' <<< "$rejected"

container=$(docker run --rm -d --network none \
    --env 'APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=' \
    --env DB_CONNECTION=sqlite --env DB_DATABASE=/tmp/scp-smoke.sqlite \
    --env "SCP_RELEASE=$revision" --env "SCP_SCHEDULER_SLOT=3251:$revision" \
    --env SCP_SCHEDULER_STATE=/run/scp-scheduler \
    --tmpfs /run/scp-scheduler:rw,uid=1001,gid=1001,mode=0775 \
    --entrypoint bash "$image" -ec '
        touch "$SCP_SCHEDULER_STATE/lock"
        printf "%s\n" "$SCP_SCHEDULER_SLOT" > "$SCP_SCHEDULER_STATE/active"
        exec /usr/local/bin/start-production
    ')

cleanup() {
    if (( $? != 0 )); then docker logs "$container" >&2 || true; fi
    docker stop --timeout 5 "$container" >/dev/null 2>&1 || true
}
trap cleanup EXIT

docker exec -i "$container" php <<'PHP'
<?php
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

try {
    touch('/tmp/scp-smoke.sqlite');
    if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
        throw new RuntimeException('Smoke database migration failed.');
    }

    try {
        Artisan::call('db:seed', ['--force' => true, '--no-interaction' => true]);
        throw new RuntimeException('Seeder unexpectedly accepted missing production administrator credentials.');
    } catch (RuntimeException $error) {
        if (! str_contains($error->getMessage(), 'Konfigurasikan email dan password Super Admin')
            || DB::table('users')->exists() || DB::table('brands')->exists()) {
            throw $error;
        }
    }

    DB::transaction(function (): void {
        $writer = App\Models\User::create([
            'name' => 'Smoke Copywriter', 'email' => 'smoke@example.test',
            'role' => 'copywriter', 'password' => 'container-smoke-only-123', 'is_active' => true,
        ]);
        $brand = $writer->brands()->create(['name' => 'Smoke test', 'slug' => 'smoke-test']);
        $plan = $brand->contentPlans()->create([
            'headline' => 'Smoke deadline', 'type' => 'single', 'is_made' => false,
            'posting_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'posting_time' => '18:30', 'platforms' => ['instagram' => true],
        ]);
        $plan->teamWorkflow()->create([
            'stage' => 'brief', 'writer_id' => $writer->id, 'brief_due_at' => now()->addHour(),
        ]);
        if (DB::table('team_notices')->exists()) {
            throw new RuntimeException('The fixture must start with no reminders.');
        }
    });
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
PHP

docker exec "$container" php -r '
    $context = stream_context_create(["http" => ["timeout" => 3]]);
    $up = @file_get_contents("http://127.0.0.1:8080/up", false, $context);
    $login = @file_get_contents("http://127.0.0.1:8080/login", false, $context);
    exit(($up === false || $login === false || !str_contains($login, "/build/assets/")) ? 1 : 0);
'

# The default container command must trigger the scheduler on its own.
for ((attempt = 0; attempt < 24; attempt++)); do
    count=$(docker exec "$container" php -r '
        $db = new PDO("sqlite:/tmp/scp-smoke.sqlite");
        echo $db->query("SELECT COUNT(*) FROM team_notices WHERE message = " .
            $db->quote("Tenggat tugas dalam 24 jam"))->fetchColumn();
    ')
    if [[ "$count" == 1 ]]; then
        echo 'Production HTTP and automatic deadline reminder passed.'
        exit 0
    fi
    if [[ "$count" != 0 ]]; then
        echo 'Deadline reminder was duplicated.' >&2
        exit 1
    fi
    sleep 4
done

echo 'The production scheduler did not create the deadline reminder.' >&2
exit 1
