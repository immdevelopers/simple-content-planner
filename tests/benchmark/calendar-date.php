<?php

// Temporary data only. Default is SQLite in memory; the optional MySQL connection uses a temporary table.
$dsn = getenv('SCP_BENCHMARK_DSN') ?: 'sqlite::memory:';
$db = new PDO($dsn, getenv('SCP_BENCHMARK_USER') ?: null, getenv('SCP_BENCHMARK_PASSWORD') ?: null);
$sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
if (($sqlite && $dsn !== 'sqlite::memory:') || (! $sqlite && $db->query('SELECT DATABASE()')->fetchColumn() !== 'scp_audit_benchmark')) {
    throw new RuntimeException('Use the isolated benchmark database.');
}
$db->exec('CREATE TEMPORARY TABLE planner_bench (id INTEGER NOT NULL PRIMARY KEY, brand_id INTEGER NOT NULL, posting_date DATE NOT NULL, posting_time VARCHAR(8), is_made INTEGER NOT NULL)');
$db->exec('CREATE INDEX bench_brand_date ON planner_bench (brand_id, posting_date)');
$epoch = new DateTimeImmutable('2023-01-01');
$dates = [];
for ($day = 0; $day < 1461; $day++) {
    $dates[] = $epoch->modify("+$day days")->format('Y-m-d');
}
$batch = $db->prepare('INSERT INTO planner_bench VALUES '.implode(', ', array_fill(0, 200, '(?,?,?,?,?)')));
$db->beginTransaction();
for ($group = 0; $group < 500; $group++) {
    $values = [];
    for ($index = 0; $index < 200; $index++) {
        $id = 1 + $group * 200 + $index;
        array_push($values, $id, 1 + $id % 100, $dates[$id * 17 % 1461], sprintf('%02d:00', $id % 24), $id % 3 === 0 ? 1 : 0);
    }
    $batch->execute($values);
}
$db->commit();
$sql = 'SELECT id FROM planner_bench WHERE brand_id IN (1, 2, 3, 4, 5) AND is_made = 0 AND %s ORDER BY posting_date, posting_time, id';
$wrappedDate = $sqlite ? 'strftime(\'%Y-%m-%d\', posting_date)' : 'DATE(posting_date)';
$old = sprintf($sql, "$wrappedDate >= ? AND $wrappedDate < ?");
$new = sprintf($sql, 'posting_date >= ? AND posting_date < ?');
$range = ['2024-01-29', '2024-03-04'];
$before = $db->prepare($old);
$after = $db->prepare($new);
$samples = [[], []];
foreach (range(0, 11) as $trial) {
    $rows = [];
    foreach ([$before, $after] as $key => $query) {
        $start = hrtime(true);
        $query->execute($range);
        $rows[$key] = $query->fetchAll(PDO::FETCH_COLUMN);
        if ($trial) {
            $samples[$key][] = (hrtime(true) - $start) / 1e6;
        }
    }
    if ($rows[0] !== $rows[1]) {
        throw new RuntimeException('Date filtering changed the selected IDs or ordering.');
    }
}
$output = ['engine' => $db->getAttribute(PDO::ATTR_SERVER_VERSION), 'rows' => 100000, 'brands' => 100, 'matched' => count($rows[0])];
foreach (['before' => $old, 'after' => $new] as $label => $query) {
    $times = array_shift($samples);
    sort($times);
    $statement = $db->prepare(($sqlite ? 'EXPLAIN QUERY PLAN ' : 'EXPLAIN ').$query);
    $statement->execute($range);
    $output[$label] = ['median_ms' => round($times[5], 3), 'explain' => $statement->fetchAll(PDO::FETCH_ASSOC)];
}
echo json_encode($output, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
