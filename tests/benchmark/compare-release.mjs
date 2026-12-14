import { execFileSync } from 'node:child_process';
import { appendFileSync, existsSync, readFileSync } from 'node:fs';
import path from 'node:path';

const [base, candidate, output, count = '100'] = process.argv.slice(2);
if (!base || !candidate || !output || !/^\d+$/.test(count) || Number(count) < 1) {
    throw new Error('Usage: node tests/benchmark/compare-release.mjs BASE CANDIDATE OUTPUT.jsonl [REQUESTS]');
}
const fixture = path.resolve('tests/benchmark/tab-render.php');
const start = Number(process.env.SCP_BENCH_START_ROUND ?? 1);
if (!Number.isInteger(start) || start < 1 || start > 3) throw new Error('SCP_BENCH_START_ROUND must be 1, 2 or 3.');
let calendar = existsSync(output) && start > 1
    ? readFileSync(output, 'utf8').trim().split('\n').map(JSON.parse).find(result => result.calendar)?.calendar.order_hash
    : undefined;
for (let round = start; round <= 3; round++) {
    const images = round % 2 ? [base, candidate] : [candidate, base];
    for (const image of images) {
        for (const tab of ['calendar', 'drive']) {
            const result = execFileSync('docker', [
                'run', '--rm', '--network', 'none', '--cpuset-cpus', process.env.SCP_BENCH_CPUS ?? '0,1',
                '--memory', '512m', '-e', 'DB_CONNECTION=sqlite', '-e', 'DB_DATABASE=:memory:',
                '-e', 'SESSION_DRIVER=array', '-e', 'APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
                '--mount', `type=bind,source=${fixture},target=/tmp/tab-render.php,readonly`,
                '--entrypoint', 'php', image, '-d', 'opcache.enable_cli=1', '/tmp/tab-render.php', count, tab,
            ], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] });
            const data = JSON.parse(result)[tab];
            if (tab === 'calendar') {
                calendar ??= data.calendar.order_hash;
                if (data.calendar.order_hash !== calendar) throw new Error('Calendar IDs or schedule order differ between versions.');
            }
            const line = JSON.stringify({ round, image, tab, ...data });
            appendFileSync(output, line + '\n');
            console.log(line);
        }
    }
}
