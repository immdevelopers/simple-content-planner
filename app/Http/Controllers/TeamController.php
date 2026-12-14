<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\TeamWorkflow;
use App\Models\User;
use App\Services\TeamWork;
use App\Support\PlannerNavigation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    public function show(Request $request, ContentPlan $contentPlan)
    {
        abort_unless(TeamWorkflow::enabled(), 404);
        $contentPlan->load('brand', 'teamWorkflow.package');
        $user = $request->user();
        $work = $contentPlan->teamWorkflow;
        $work?->setRelation('plan', $contentPlan);
        $package = $work?->package;
        abort_unless($user->isSuperAdmin() || $user->can('view', $contentPlan)
            || ($work?->isAssigned($user, 'uploader_id') && in_array($work->stage, ['ready', 'published'], true)), 403);

        $canAssign = $user->isSuperAdmin() && ! $contentPlan->trashed();
        $canSend = ! $contentPlan->trashed() && $work?->stage === 'brief' && $work->isAssigned($user, 'writer_id');
        $members = $canAssign || $canSend
            ? User::where('is_active', true)->whereIn('role', TeamWorkflow::ROLES)->orderBy('name')->get(['id', 'name', 'role'])->groupBy('role')
            : collect();
        $events = $user->isSuperAdmin() && $work ? DB::table('team_workflow_events')
            ->leftJoin('users', 'users.id', '=', 'team_workflow_events.actor_id')
            ->where('team_workflow_id', $work->id)->orderByDesc('team_workflow_events.id')
            ->select('action', 'data', 'team_workflow_events.created_at', 'users.name')->paginate(15, pageName: 'history_page') : null;
        $legacyCandidates = $contentPlan->drivePackages()->where('brand_id', $contentPlan->brand_id);
        $needsLegacyPackage = ! $package && $legacyCandidates->exists();
        $legacyPackages = $canAssign && $needsLegacyPackage ? $legacyCandidates->get(['id', 'title', 'status']) : collect();

        return view('team.show', compact('contentPlan', 'work', 'package', 'canAssign', 'canSend', 'members', 'events', 'legacyPackages', 'needsLegacyPackage'));
    }

    public function change(Request $request, ContentPlan $contentPlan, string $action, TeamWork $work)
    {
        abort_unless(TeamWorkflow::enabled(), 404);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'writer_id' => ['nullable', 'integer', 'min:1'],
            'producer_id' => ['nullable', 'integer', 'min:1'],
            'uploader_id' => ['nullable', 'integer', 'min:1'],
            'package_id' => ['nullable', 'integer', 'min:1'],
            'material_revision' => ['nullable', 'integer', 'min:1'],
            'confirm_manual_deadlines' => ['sometimes', 'accepted'],
            'brief_due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'production_due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'posting_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'posting_time' => ['nullable', 'date_format:H:i'],
            'confirmed' => ['sometimes', 'accepted'],
            'return_to' => ['sometimes', Rule::in(['upload'])],
            'reason' => ['nullable', 'string', 'max:1500'],
            'platform' => ['nullable', 'string', 'max:32'],
            'published_url' => ['nullable', 'url:http,https', 'max:2048'],
        ]);
        $updated = $work->change($contentPlan, $request->user(), $action, $data);
        $target = match ($action) {
            'package' => $updated->package->preparationUrl(),
            'produced' => ($data['return_to'] ?? null) === 'upload' && $updated->package ? $updated->package->preparationUrl() : $contentPlan->teamUrl(),
            'publish' => $updated->package->browserUrl(),
            'handoff', 'asset_revision', 'brief_revision' => route('brands.index', ['tab' => 'space']),
            default => $contentPlan->teamUrl(),
        };

        return redirect()->to($target)->with('success', match ($action) {
            'send' => 'Brief dikirim ke Cam-Edit.',
            'handoff' => 'Materi diserahkan ke Uploader.',
            'publish' => 'Konfirmasi tayang tersimpan.',
            default => 'Tugas diperbarui.',
        });
    }

    public function defaultUploader(Request $request, Brand $brand)
    {
        abort_unless(TeamWorkflow::enabled() && $request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'default_uploader_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'uploader')->where('is_active', true)],
        ]);
        $brand->default_uploader_id = $data['default_uploader_id'] ?? null;
        $brand->save();

        return back()->with('success', 'Uploader default diperbarui untuk penugasan berikutnya.');
    }

    public function notices(Request $request)
    {
        abort_unless(TeamWorkflow::enabled(), 404);
        $query = DB::table('team_notices')->where('user_id', $request->user()->id);
        $items = $this->noticeItems(clone $query)
            ->orderByRaw('CASE WHEN team_notices.read_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('team_notices.id')->limit(12)->get()
            ->map(fn ($notice) => [...(array) $notice, 'url' => route('team.notices.open', $notice->id)]);

        return response()->json(['unread' => (clone $query)->whereNull('read_at')->count(), 'items' => $items])
            ->header('Cache-Control', 'private, no-store');
    }

    public function noticeHistory(Request $request)
    {
        abort_unless(TeamWorkflow::enabled(), 404);
        $unreadOnly = $request->boolean('unread');
        $query = DB::table('team_notices')->where('user_id', $request->user()->id);
        $notices = $this->noticeItems($query)->when($unreadOnly, fn ($items) => $items->whereNull('team_notices.read_at'))
            ->orderByDesc('team_notices.id')->paginate(20)->withQueryString();
        $tabs = PlannerNavigation::tabs($request->user(), true);

        return response()->view('team.notice-history', compact('notices', 'unreadOnly', 'tabs'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function noticeItems(Builder $query): Builder
    {
        return $query->join('team_workflows', 'team_workflows.id', '=', 'team_notices.team_workflow_id')
            ->join('content_plans', 'content_plans.id', '=', 'team_workflows.content_plan_id')
            ->select('team_notices.id', 'team_notices.message', 'team_notices.read_at', 'team_notices.created_at', 'content_plans.headline');
    }

    public function openNotice(Request $request, int $notice)
    {
        abort_unless(TeamWorkflow::enabled(), 404);
        $query = DB::table('team_notices')->where('user_id', $request->user()->id)->where('id', $notice);
        $item = (clone $query)->first();
        abort_unless($item, 404);
        $query->whereNull('read_at')->update(['read_at' => now()]);
        $work = TeamWorkflow::with(['plan' => fn ($plan) => $plan->withTrashed(), 'package'])->findOrFail($item->team_workflow_id);

        return redirect()->to($work->actionUrl($request->user()) ?? route('brands.index', ['tab' => 'space']));
    }
}
