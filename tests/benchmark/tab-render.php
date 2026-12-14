<?php

// Run against an application image with no production mounts or network.
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->useEnvironmentPath('/tmp');
$app->make(ConsoleKernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:'
    || config('session.driver') !== 'array') {
    throw new RuntimeException('This benchmark requires isolated in-memory SQLite and array sessions.');
}
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('Benchmark migration failed.');
}
$user = User::create(['name' => 'Benchmark', 'email' => 'render@example.test', 'password' => 'Benchmark password', 'role' => 'super_admin', 'is_active' => true]);
DB::transaction(function () use ($user): void {
    foreach (range(1, 100) as $brand) {
        DB::table('brands')->insert(['id' => $brand, 'user_id' => $user->id, 'name' => "Brand $brand", 'slug' => "brand-$brand"]);
        $plans = [];
        foreach (['2026-12', '2027-01'] as $month) {
            foreach (range(1, 20) as $day) {
                $plans[] = [
                    'brand_id' => $brand, 'headline' => "Content $brand/$day/$month", 'posting_date' => sprintf('%s-%02d', $month, $day),
                    'posting_time' => sprintf('%02d:%02d', 8 + intdiv($brand, 60), $brand % 60),
                    'type' => 'story', 'platforms' => '{"instagram":true}', 'is_made' => $day % 2,
                ];
            }
        }
        DB::table('content_plans')->insert($plans);
    }
});

$kernel = $app->make(Kernel::class);
$sampleCount = (int) ($argv[1] ?? 20);
$tabs = array_slice($argv, 2) ?: ['drive', 'calendar', 'overview'];
$output = [];
$sqlCount = 0;
$sqlTime = 0.0;
$viewStarted = 0;
DB::listen(function ($query) use (&$sqlCount, &$sqlTime): void {
    $sqlCount++;
    $sqlTime += $query->time;
});
View::composer('brands.index', function () use (&$viewStarted): void {
    $viewStarted = hrtime(true);
});
foreach ($tabs as $tab) {
    $samples = [];
    $fingerprint = null;
    $cold = null;
    for ($trial = -5; $trial < $sampleCount; $trial++) {
        $request = Request::create("http://localhost/brands?tab=$tab&period=2026-12&view=agenda&brands=5,9&status=brief");
        Auth::guard()->setUser($user);
        $sqlCount = 0;
        $sqlTime = 0.0;
        $viewStarted = 0;
        memory_reset_peak_usage();
        $startingMemory = memory_get_usage();
        $start = hrtime(true);
        $response = $kernel->handle($request);
        $end = hrtime(true);
        if ($response->getStatusCode() !== 200 || ! $viewStarted) {
            throw new RuntimeException("Unexpected $tab response: ".$response->getStatusCode());
        }
        $stats = [
            'ms' => ($end - $start) / 1e6,
            'sql_count' => $sqlCount,
            'sql_ms' => $sqlTime,
            'blade_ms' => ($end - $viewStarted) / 1e6,
            'html_bytes' => strlen($response->getContent()),
            'memory_bytes' => memory_get_peak_usage() - $startingMemory,
        ];
        if ($trial === -5) {
            $cold = $stats;
        }
        if ($trial >= 0) {
            $samples[] = $stats;
        }
        if ($tab === 'calendar' && in_array($trial, [-5, $sampleCount - 1], true)) {
            $marker = '<script type="application/json" data-overview-data>';
            $html = $response->getContent();
            $startTag = strpos($html, $marker);
            $endTag = $startTag === false ? false : strpos($html, '</script>', $startTag);
            if ($endTag === false) {
                throw new RuntimeException('Calendar payload missing.');
            }
            $offset = $startTag + strlen($marker);
            $data = json_decode(substr($html, $offset, $endTag - $offset), true, flags: JSON_THROW_ON_ERROR);
            $projection = [
                array_column($data['plans'], 'id'),
                array_map(fn ($plan) => [$plan['brand_id'], $plan['date'], $plan['headline']], $data['next_plans']),
            ];
            $identity = ['count' => array_map('count', $projection), 'order_hash' => hash('sha256', json_encode($projection, JSON_THROW_ON_ERROR))];
            if ($fingerprint !== null && $identity !== $fingerprint) {
                throw new RuntimeException('Calendar order changed between requests.');
            }
            $fingerprint = $identity;
        }
        $kernel->terminate($request, $response);
        unset($response, $request);
    }
    $percentile = static function (string $key, float $p) use ($samples): float {
        $values = array_column($samples, $key);
        sort($values, SORT_NUMERIC);

        return round($values[(int) ceil(count($values) * $p) - 1], 3);
    };
    $output[$tab] = [
        'samples' => $sampleCount,
        'errors' => 0,
        'cold' => $cold,
        'p50_ms' => $percentile('ms', 0.50),
        'p95_ms' => $percentile('ms', 0.95),
        'sql_count' => $percentile('sql_count', 0.50),
        'sql_p50_ms' => $percentile('sql_ms', 0.50),
        'blade_p50_ms' => $percentile('blade_ms', 0.50),
        'html_bytes' => $percentile('html_bytes', 0.50),
        'peak_additional_bytes' => $percentile('memory_bytes', 1),
        'calendar' => $fingerprint,
    ];
}
echo json_encode($output, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
