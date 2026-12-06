<?php

namespace App\Services;

use App\Models\ContentPlan;
use App\Models\DrivePackage;
use App\Models\TeamWorkflow;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeamWork
{
    public function __construct(private readonly DriveReadiness $readiness) {}

    public function change(ContentPlan $plan, User $actor, string $action, array $input): TeamWorkflow
    {
        return DB::transaction(function () use ($plan, $actor, $action, $input): TeamWorkflow {
            $plan = ContentPlan::lockForUpdate()->findOrFail($plan->id);
            $actor = User::findOrFail($actor->id);
            abort_unless($actor->is_active, 403);
            $work = $plan->teamWorkflow()->first();
            if (! $work) {
                abort_unless($actor->isSuperAdmin() && $action === 'assign', 403);
                $work = $plan->teamWorkflow()->create(['stage' => $plan->is_made ? 'review' : 'brief'])->refresh();
            }

            $field = match ($action) {
                'send' => 'writer_id',
                'start', 'brief_revision', 'produced', 'package', 'handoff' => 'producer_id',
                'publish', 'asset_revision' => 'uploader_id',
                default => null,
            };
            abort_unless($field ? $work->isAssigned($actor, $field) : $actor->isSuperAdmin(), 403);
            $this->require((int) $input['version'] === (int) $work->version, 'Tugas sudah diperbarui. Muat ulang untuk melihat keadaan terbaru.');

            $before = $work->stage;
            $recipient = null;
            $event = [];
            switch ($action) {
                case 'assign':
                    $this->require($before !== 'published', 'Konten sudah tayang. Gunakan koreksi publikasi untuk perubahan.');
                    foreach (TeamWorkflow::ROLES as $key => $role) {
                        if (array_key_exists($key, $input)) {
                            $work->{$key} = isset($input[$key]) ? $this->member($input[$key], $role)->id : null;
                        }
                    }
                    foreach (['brief_due_at', 'production_due_at'] as $key) {
                        if (array_key_exists($key, $input)) {
                            $work->{$key} = $input[$key] ? Carbon::parse($input[$key], 'Asia/Jakarta')->setTimezone(config('app.timezone')) : null;
                        }
                    }
                    if ($before === 'review' && $work->writer_id) {
                        $work->stage = 'brief';
                    }
                    if (! empty($input['package_id'])) {
                        $this->require(! $work->package_id && in_array($before, ['brief', 'review'], true), 'Pilih paket lama pada awal penugasan.');
                        $legacy = $plan->drivePackages()->lockForUpdate()->findOrFail($input['package_id']);
                        $legacy->fill(DrivePlannerSelection::metadata($plan));
                        if ($legacy->status === 'ready') {
                            $this->member($work->uploader_id, 'uploader');
                            $this->require($plan->posting_time, 'Lengkapi jam tayang planner sebelum meneruskan paket lama.');
                            foreach ($this->readiness->checks($legacy) as $check) {
                                $this->require($check['met'], $check['message']);
                            }
                            $work->stage = 'ready';
                        }
                        $legacy->save();
                        $work->package_id = $legacy->id;
                    }
                    $event = $work->only(['writer_id', 'producer_id', 'uploader_id', 'brief_due_at', 'production_due_at']);
                    $ownerField = $work->responsibility();
                    $recipient = $ownerField && ($work->isDirty($ownerField) || $before !== $work->stage) ? $work->{$ownerField} : null;
                    break;
                case 'send':
                    $this->require($before === 'brief', 'Brief sudah dikirim atau belum ditugaskan.');
                    $this->require(! empty($input['confirmed']), 'Centang bahwa brief siap dikirim.');
                    $this->require($plan->posting_time && trim(html_entity_decode(strip_tags((string) $plan->detail_html))) !== '', 'Isi brief dan jam tayang sebelum mengirim.');
                    $work->producer_id = $this->member($input['producer_id'] ?? $work->producer_id, 'pic')->id;
                    $work->uploader_id = $this->member($input['uploader_id'] ?? $work->uploader_id ?? $plan->brand->default_uploader_id, 'uploader')->id;
                    $this->require($work->writer_id || $actor->isSuperAdmin(), 'Tetapkan penanggung jawab brief.');
                    $scheduled = Carbon::parse($plan->posting_date->toDateString().' '.$plan->posting_time, 'Asia/Jakarta');
                    $work->brief_due_at ??= $scheduled->copy()->subDays(2)->setTimezone(config('app.timezone'));
                    $work->production_due_at ??= $scheduled->copy()->subDay()->setTimezone(config('app.timezone'));
                    $work->brief_revision++;
                    $work->stage = 'queued';
                    $work->revision_reason = null;
                    $recipient = $work->producer_id;
                    $event = [
                        'revision' => $work->brief_revision,
                        'brief' => $plan->only(['headline', 'detail_html', 'note_html', 'document_link', 'type', 'platforms']),
                        'image_ids' => $plan->images()->pluck('id')->all(),
                        'schedule' => $plan->formatted_schedule,
                        'producer_id' => $work->producer_id,
                        'uploader_id' => $work->uploader_id,
                    ];
                    break;
                case 'start':
                    $this->require($before === 'queued', 'Tugas belum siap dimulai.');
                    $work->stage = 'production';
                    break;
                case 'brief_revision':
                    $this->require(in_array($before, ['queued', 'production', 'materials'], true), 'Brief tidak dapat dikembalikan pada tahap ini.');
                    $this->require($work->writer_id, 'Minta Iboy menetapkan Copywriter dahulu.');
                    $work->stage = 'brief';
                    $work->revision_reason = $this->reason($input);
                    $plan->update(['is_made' => false]);
                    $recipient = $work->writer_id;
                    break;
                case 'produced':
                    $this->require($before === 'production', 'Mulai produksi terlebih dahulu.');
                    $this->require(! empty($input['confirmed']), 'Centang Produksi selesai.');
                    $plan->update(['is_made' => true]);
                    $work->stage = 'materials';
                    break;
                case 'package':
                    $this->require(in_array($before, ['production', 'materials'], true), 'Mulai produksi sebelum mengunggah materi.');
                    if ($work->package_id) {
                        return $work;
                    }
                    $this->require(! $plan->drivePackages()->exists(), 'Ada paket lama untuk konten ini. Minta Iboy memilih paket yang dipakai di pengelolaan tugas.');
                    $package = $plan->brand->drivePackages()->create([
                        ...DrivePlannerSelection::metadata($plan),
                        'content_plan_id' => $plan->id,
                        'status' => 'draft',
                        'created_by' => $actor->id,
                    ]);
                    $work->package_id = $package->id;
                    break;
                case 'handoff':
                    $this->require($before === 'materials', 'Tandai produksi selesai sebelum menyerahkan materi.');
                    $this->member($work->uploader_id, 'uploader');
                    $package = $this->package($work);
                    $this->require($package->status === 'draft', 'Paket sudah diserahkan.');
                    foreach ($this->readiness->checks($package, forHandoff: true) as $check) {
                        $this->require($check['met'], $check['message']);
                    }
                    $package->update(['status' => 'ready', 'ready_by' => $actor->id, 'ready_at' => now()]);
                    $work->stage = 'ready';
                    $work->revision_reason = null;
                    $recipient = $work->uploader_id;
                    break;
                case 'asset_revision':
                    $this->require($before === 'ready' && empty($work->publications), 'Setelah ada platform tayang, minta Iboy melakukan koreksi.');
                    $this->member($work->producer_id, 'pic');
                    $this->package($work)->update(['status' => 'draft', 'ready_by' => null, 'ready_at' => null]);
                    $work->stage = 'materials';
                    $work->revision_reason = $this->reason($input);
                    $recipient = $work->producer_id;
                    break;
                case 'publish':
                    $this->require($before === 'ready' && $this->package($work)->status === 'ready', 'Materi belum siap tayang.');
                    $this->require(! empty($input['confirmed']), 'Centang bahwa konten sudah tayang.');
                    $platform = $input['platform'] ?? '';
                    $records = $work->publications ?? [];
                    $this->require(in_array($platform, $this->platforms($plan), true) && ! isset($records[$platform]), 'Platform tidak tersedia atau sudah dicentang.');
                    $records[$platform] = ['by' => $actor->id, 'at' => now()->toIso8601String(), 'url' => $input['published_url'] ?? null];
                    $work->publications = $records;
                    if (! array_diff($this->platforms($plan), array_keys($records))) {
                        $work->stage = 'published';
                    }
                    $event = ['platform' => $platform, 'publication' => $records[$platform]];
                    break;
                case 'correct_publication':
                    $records = $work->publications ?? [];
                    $platform = $input['platform'] ?? '';
                    $this->require(isset($records[$platform]), 'Belum ada catatan tayang untuk platform tersebut.');
                    $event = ['platform' => $platform, 'previous' => $records[$platform], 'reason' => $this->reason($input)];
                    unset($records[$platform]);
                    $work->publications = $records;
                    $work->stage = 'ready';
                    $recipient = $work->uploader_id;
                    break;
                case 'schedule':
                    $this->require($before !== 'published', 'Konten sudah tayang.');
                    $this->require(! empty($input['posting_date']) && ! empty($input['posting_time']), 'Isi tanggal dan jam tayang.');
                    $event = ['previous' => $plan->formatted_schedule, 'new' => $input['posting_date'].' '.$input['posting_time']];
                    $plan->update(['posting_date' => $input['posting_date'], 'posting_time' => $input['posting_time']]);
                    break;
                default:
                    abort(404);
            }

            $work->version++;
            $work->save();
            $this->record($work, $actor, $action, [
                'from' => $before, 'to' => $work->stage, ...$event,
                'revision_reason' => $work->revision_reason,
            ]);
            $message = match ($action) {
                'assign' => 'Penugasan diperbarui',
                'send' => 'Brief baru siap diproduksi',
                'brief_revision' => 'Brief perlu direvisi',
                'handoff' => 'Materi siap tayang',
                'asset_revision' => 'Materi perlu diperbaiki',
                'correct_publication' => 'Catatan tayang dikoreksi',
                'schedule' => 'Jadwal tayang berubah',
                default => null,
            };
            if ($message) {
                $recipients = $action === 'schedule'
                    ? array_unique(array_filter([$work->writer_id, $work->producer_id, $work->uploader_id]))
                    : array_filter([$recipient]);
                foreach ($recipients as $id) {
                    $this->notice($work, (int) $id, $action.':'.$work->version, $message);
                }
            }

            return $work;
        }, 3);
    }

    public function record(TeamWorkflow $work, User $actor, string $action, array $data): void
    {
        DB::table('team_workflow_events')->insert([
            'team_workflow_id' => $work->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    public function notice(TeamWorkflow $work, int $id, string $event, string $message): void
    {
        if (! User::whereKey($id)->where('is_active', true)->exists()) {
            return;
        }

        DB::table('team_notices')->insertOrIgnore([
            'user_id' => $id,
            'team_workflow_id' => $work->id,
            'source_key' => $work->id.':'.$id.':'.$event,
            'message' => $message,
            'created_at' => now(),
        ]);
    }

    public function remind(): void
    {
        TeamWorkflow::query()->whereIn('stage', ['brief', 'queued', 'production', 'materials', 'ready'])
            ->with('plan')->chunkById(100, function ($workflows): void {
                foreach ($workflows as $work) {
                    $field = $work->responsibility();
                    $recipient = $work->{$field};
                    $due = $work->dueAt();
                    if (! $recipient || ! $due || $due->gt(now()->addDay())) {
                        continue;
                    }
                    $late = $due->lte(now());
                    $source = $work->id.':'.$recipient.':due:'.$field.':'.$due->timestamp.':'.($late ? 'late' : 'soon');
                    $message = $late ? 'Tugas melewati tenggat' : 'Tenggat tugas dalam 24 jam';

                    // Recheck the assignment and the member's current role in the insert itself.
                    DB::table('team_notices')->insertOrIgnoreUsing(
                        ['user_id', 'team_workflow_id', 'source_key', 'message', 'created_at'],
                        DB::table('team_workflows')->join('users', 'users.id', '=', 'team_workflows.'.$field)
                            ->where('team_workflows.id', $work->id)->where('team_workflows.version', $work->version)
                            ->where('team_workflows.stage', $work->stage)
                            ->where('users.id', $recipient)->where('users.is_active', true)
                            ->where('users.role', TeamWorkflow::ROLES[$field])
                            ->selectRaw('users.id, team_workflows.id, ?, ?, ?', [$source, $message, now()])
                    );
                }
            });
    }

    private function member(mixed $id, string $role): User
    {
        $user = User::whereKey($id)->where('role', $role)->where('is_active', true)->first();
        $this->require($user !== null, 'Pilih penanggung jawab aktif dengan peran yang sesuai.');

        return $user;
    }

    private function package(TeamWorkflow $work): DrivePackage
    {
        $package = $work->package()->lockForUpdate()->first();
        $this->require($package !== null, 'Siapkan paket materi terlebih dahulu.');

        return $package;
    }

    private function platforms(ContentPlan $plan): array
    {
        return array_keys(array_filter($plan->platforms ?? []));
    }

    private function reason(array $input): string
    {
        $reason = trim($input['reason'] ?? '');
        $this->require($reason !== '', 'Tuliskan alasan agar tim tahu apa yang perlu diperbaiki.');

        return $reason;
    }

    private function require(mixed $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['workflow' => $message]);
        }
    }
}
