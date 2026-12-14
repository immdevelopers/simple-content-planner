<?php

namespace App\Services;

use App\Models\ContentPlan;
use App\Models\TeamWorkflow;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeamDashboard
{
    public const REVIEW_REASONS = [
        'unassigned' => 'Belum ada penugasan',
        'legacy' => 'Status produksi lama',
        'owner' => 'Penanggung jawab perlu diperiksa',
    ];

    public function data(Request $request, string $tab): array
    {
        $viewer = $request->user();
        $personnel = $viewer->isSuperAdmin() ? User::select('id', 'name', 'role', 'is_active')->orderBy('name')->get() : collect();
        $person = $personnel->firstWhere('id', $request->integer('person')) ?? $viewer;
        $mode = in_array($request->query('tasks'), ['waiting', 'done', 'review'], true) ? $request->query('tasks') : 'active';
        $search = is_string($request->query('task_q')) ? mb_substr(trim($request->query('task_q')), 0, 100) : '';
        $scope = TeamWorkflow::query()->whereHas('plan');
        $fields = array_keys(TeamWorkflow::ROLES);
        $assigned = fn ($query, $id) => $query->where(function ($query) use ($fields, $id): void {
            foreach ($fields as $field) {
                $query->orWhere($field, $id);
            }
        });
        $current = static function ($query, User $member, bool $active) {
            $field = array_search($member->role, TeamWorkflow::ROLES, true);
            if (! $member->is_active || $field === false) {
                return $query->whereRaw('1 = 0');
            }

            $query->where($field, $member->id);

            return $active
                ? $query->whereIn('stage', TeamWorkflow::OWNER_STAGES[$field])
                : $query->whereNotIn('stage', [...TeamWorkflow::OWNER_STAGES[$field], 'published', 'review']);
        };
        $counts = fn (User $member): array => [
            'active' => $current(clone $scope, $member, true)->count(),
            'waiting' => $current(clone $scope, $member, false)->count(),
            'done' => $assigned(clone $scope, $member->id)->where('stage', 'published')->count(),
        ];
        $personal = $counts($viewer);
        $personCounts = $tab === 'space' && $person->id !== $viewer->id ? $counts($person) : $personal;
        $focus = $personal['active'] ? $this->inPriorityOrder($current(clone $scope, $viewer, true))->first() : null;
        $adminOverview = $tab === 'overview' && $viewer->isSuperAdmin() && $request->query('summary') !== 'mine';
        $teamRoster = $adminOverview ? $this->teamRoster($personnel) : collect();
        $teamActivity = $adminOverview ? $this->recentActivity() : collect();
        $teamReviewCount = $adminOverview ? $this->plansToReview()->count() : 0;
        $matches = fn ($plan) => $plan->where(fn ($query) => $query->whereLike('headline', '%'.$search.'%')
            ->orWhereHas('brand', fn ($brand) => $brand->whereLike('name', '%'.$search.'%')));
        $tasks = null;
        $review = null;
        $daily = null;
        $reviewBrand = null;
        $reviewMonth = null;
        $reviewReason = null;
        if ($tab === 'space' && $mode === 'review' && $viewer->isSuperAdmin()) {
            $reviewBrand = filter_var($request->query('review_brand'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
            $month = $request->query('review_month');
            $reviewMonth = is_string($month) && preg_match('/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/D', $month)
                ? CarbonImmutable::createFromFormat('!Y-m', $month, 'Asia/Jakarta') : null;
            $reason = $request->query('review_reason');
            $reviewReason = is_string($reason) && isset(self::REVIEW_REASONS[$reason]) ? $reason : null;
            $review = $this->plansToReview($reviewReason)->with('brand', 'teamWorkflow')
                ->when($reviewBrand, fn ($query) => $query->where('brand_id', $reviewBrand))
                ->when($reviewMonth, fn ($query) => $query->forMonth($reviewMonth->year, $reviewMonth->month))
                ->when($search !== '', $matches)->orderByDesc('posting_date')->orderByDesc('id')
                ->paginate(15, pageName: 'tasks_page')->withQueryString();
        } elseif ($tab === 'space') {
            $mode = $mode === 'review' ? 'active' : $mode;
            $daily = $person->is_active ? $this->dailyTasks($current(clone $scope, $person, true)) : null;
            $scope = match ($mode) {
                'active' => $current($scope, $person, true),
                'waiting' => $current($scope, $person, false),
                'done' => $assigned($scope, $person->id)->where('stage', 'published'),
            };
            $tasks = $this->inPriorityOrder($scope)
                ->when($search !== '', fn ($query) => $query->whereHas('plan', $matches))
                ->paginate(15, pageName: 'tasks_page')->withQueryString();
        }

        return ['teamPersonnel' => $personnel, 'teamPerson' => $person, 'teamMode' => $mode, 'teamTasks' => $tasks, 'teamReview' => $review, 'teamPersonal' => $personal, 'teamPersonCounts' => $personCounts, 'teamFocus' => $focus, 'teamSearch' => $search, 'teamDaily' => $daily, ...compact('teamRoster', 'teamActivity', 'teamReviewCount', 'reviewBrand', 'reviewMonth', 'reviewReason')];
    }

    private function plansToReview(?string $reason = null)
    {
        return ContentPlan::query()->where(function ($query) use ($reason): void {
            if ($reason === null || $reason === 'unassigned') {
                $query->orWhere(fn ($plan) => $plan->where('is_made', false)->whereDoesntHave('teamWorkflow'));
            }
            if ($reason === null || $reason === 'legacy') {
                $query->orWhere(fn ($plan) => $plan->where('is_made', true)->whereDoesntHave('teamWorkflow'))
                    ->orWhereHas('teamWorkflow', fn ($work) => $work->where('stage', 'review'))
                    ->orWhere(fn ($plan) => $plan->whereHas('drivePackages')
                        ->whereHas('teamWorkflow', fn ($work) => $work->whereNull('package_id')->whereIn('stage', ['brief', 'queued', 'production', 'materials'])));
            }
            if ($reason === null || $reason === 'owner') {
                $query->orWhereHas('teamWorkflow', function ($work): void {
                    foreach (TeamWorkflow::OWNER_STAGES as $field => $stages) {
                        $work->orWhere(fn ($q) => $q->whereIn('stage', $stages)->whereNotExists(
                            fn ($member) => $member->from('users')->whereColumn('users.id', 'team_workflows.'.$field)
                                ->where('is_active', true)->where('role', TeamWorkflow::ROLES[$field])
                        ));
                    }
                });
            }
        });
    }

    private function dailyTasks($query): array
    {
        $now = now('Asia/Jakarta')->toImmutable();
        $tomorrow = $now->addDay()->startOfDay();
        $end = $tomorrow->addDays(7);
        $inDatabaseZone = fn ($date) => $date->setTimezone(config('app.timezone'))->toDateTimeString();
        $due = TeamWorkflow::dueSql();
        $base = $this->inPriorityOrder($query);
        $today = (clone $base)->whereRaw("$due < ?", [$inDatabaseZone($tomorrow)])
            ->paginate(10, pageName: 'today_page')->withQueryString()->fragment('team-daily-today');
        $week = (clone $base)->whereRaw("$due >= ? AND $due < ?", [$inDatabaseZone($tomorrow), $inDatabaseZone($end)]);
        $counts = DB::query()->fromSub((clone $week)->reorder()->select([])->selectRaw("$due AS effective_due")->toBase(), 'deadlines');
        foreach (range(0, 6) as $offset) {
            $day = $tomorrow->addDays($offset);
            $counts->selectRaw("SUM(CASE WHEN effective_due >= ? AND effective_due < ? THEN 1 ELSE 0 END) AS day_$offset",
                [$inDatabaseZone($day), $inDatabaseZone($day->addDay())]);
        }
        $counts = (array) $counts->first();
        $deadlineCounts = collect(range(0, 6))->mapWithKeys(fn ($offset) => [
            $tomorrow->addDays($offset)->toDateString() => (int) ($counts["day_$offset"] ?? 0),
        ]);
        $entry = function (TeamWorkflow $work) use ($now): array {
            $due = $work->dueAt()->toImmutable()->setTimezone('Asia/Jakarta');

            return ['task' => $work, 'time' => $due, 'is_deadline' => true, 'late' => $due->lte($now)];
        };

        return [
            'date' => $now,
            'today' => $today->getCollection()->map($entry),
            'today_pages' => $today,
            'upcoming' => $week->limit(12)->get()->map($entry),
            'upcoming_count' => $deadlineCounts->sum(),
            'deadline_counts' => $deadlineCounts,
            'late_count' => (clone $base)->reorder()->whereRaw("$due <= ?", [$inDatabaseZone($now)])->count(),
        ];
    }

    private function inPriorityOrder($query)
    {
        return $query->with('plan.brand', 'plan.teamWorkflow', 'package')
            ->join('content_plans', 'content_plans.id', '=', 'team_workflows.content_plan_id')
            ->select('team_workflows.*')
            ->orderByRaw('COALESCE('.TeamWorkflow::dueSql().', content_plans.posting_date)')
            ->orderBy('team_workflows.id');
    }

    private function teamRoster($personnel)
    {
        $assignments = null;
        foreach (TeamWorkflow::OWNER_STAGES as $field => $stages) {
            $slots = implode(', ', array_fill(0, count($stages), '?'));
            $byRole = DB::table('team_workflows')->join('users', 'users.id', '=', 'team_workflows.'.$field)
                ->join('content_plans', 'content_plans.id', '=', 'team_workflows.content_plan_id')->whereNull('content_plans.deleted_at')
                ->where(fn ($q) => $q->where('stage', 'published')->orWhere(fn ($member) => $member
                    ->where('users.is_active', true)->where('users.role', TeamWorkflow::ROLES[$field])))
                ->selectRaw("$field AS person_id, team_workflows.id AS workflow_id, stage, CASE WHEN stage IN ($slots) THEN 1 ELSE 0 END AS current_slot", $stages);
            $assignments = $assignments ? $assignments->unionAll($byRole) : $byRole;
        }
        $unique = DB::query()->fromSub($assignments, 'assignments')
            ->selectRaw('person_id, workflow_id, stage, MAX(current_slot) AS current_slot')
            ->groupBy('person_id', 'workflow_id', 'stage');
        $totals = DB::query()->fromSub($unique, 'assignments')
            ->selectRaw("person_id, SUM(current_slot) AS pending,
                SUM(CASE WHEN current_slot = 0 AND stage NOT IN ('published', 'review') THEN 1 ELSE 0 END) AS waiting,
                SUM(CASE WHEN stage = 'published' THEN 1 ELSE 0 END) AS done")
            ->groupBy('person_id')->get()->keyBy('person_id');

        return $personnel->map(function (User $member) use ($totals): array {
            $count = $totals->get($member->id);

            return ['person' => $member, 'active' => (int) ($count->pending ?? 0), 'waiting' => (int) ($count->waiting ?? 0), 'done' => (int) ($count->done ?? 0)];
        })->sortBy([['person.is_active', 'desc'], ['active', 'desc'], ['person.name', 'asc']])->values();
    }

    private function recentActivity()
    {
        return DB::table('team_workflow_events as events')
            ->join('team_workflows as work', 'work.id', '=', 'events.team_workflow_id')
            ->join('content_plans as plans', 'plans.id', '=', 'work.content_plan_id')
            ->leftJoin('users as actor', 'actor.id', '=', 'events.actor_id')
            ->orderByDesc('events.id')->limit(5)
            ->get(['events.action', 'events.created_at', 'actor.name', 'plans.id as plan_id', 'plans.headline']);
    }
}
