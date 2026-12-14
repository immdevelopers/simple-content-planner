
// Appended to the image's unmodified console routes by the local release lab.
$cleanup->everyMinute();
$auditReleaseEvent = static function (string $phase, object $event): void {
    $command = str_contains($event->task->command ?? '', 'team:remind') ? 'team:remind' : 'media:cleanup';
    $slot = getenv('SCP_RELEASE');
    $db = Illuminate\Support\Facades\DB::class;
    $row = [
        'slot' => $slot, 'phase' => $phase, 'command' => $command, 'time' => microtime(true),
        'workflow_ids' => $db::table('team_workflows')->orderBy('id')->pluck('id'),
        'notices' => $db::table('team_notices')->orderBy('id')->pluck('source_key'),
        'cleanup_ids' => $db::table('media_deletions')->orderBy('id')->pluck('id'),
        'exit' => $event->task->exitCode ?? null,
    ];
    file_put_contents('/lab/trace.jsonl', json_encode($row, JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);
    if ($phase === 'start' && $command === 'team:remind' && is_file('/lab/hold-'.$slot)) {
        sleep(10);
    }
};
foreach ([
    Illuminate\Console\Events\ScheduledTaskStarting::class => 'start',
    Illuminate\Console\Events\ScheduledTaskFinished::class => 'finish',
    Illuminate\Console\Events\ScheduledTaskFailed::class => 'failed',
] as $eventClass => $phase) {
    Illuminate\Support\Facades\Event::listen($eventClass, fn ($event) => $auditReleaseEvent($phase, $event));
}
