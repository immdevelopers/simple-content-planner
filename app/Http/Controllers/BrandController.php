<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBrandRequest;
use App\Http\Requests\UpdateBrandRequest;
use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\DriveFile;
use App\Models\TeamWorkflow;
use App\Models\User;
use App\Services\DriveBrowser;
use App\Services\IndonesianHolidays;
use App\Services\MediaCleanupService;
use App\Services\MediaStorageService;
use App\Services\TeamDashboard;
use App\Support\PlannerNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class BrandController extends Controller
{
    public function __construct(private readonly MediaStorageService $media, private readonly MediaCleanupService $cleanup) {}

    public function index(Request $request, IndonesianHolidays $holidays, DriveBrowser $drive): View
    {
        $user = $request->user();
        $team = TeamWorkflow::enabled();
        $tabs = PlannerNavigation::tabs($user, $team);
        if ($team) {
            abort_if(in_array($request->query('tab'), ['space', 'brand', 'upload', 'drive', 'settings'], true) && ! isset($tabs[$request->query('tab')]), 403);
        }
        $tab = $request->query('tab');
        $activeTab = is_string($tab) && isset($tabs[$tab]) ? $tab : 'overview';

        $brands = Brand::query()
            ->withCount('contentPlans', 'driveFolders')
            ->withCount(['drivePackages' => fn ($q) => $q->when($team && ! $user->isSuperAdmin(), fn ($q) => $q->where('status', 'ready'))])
            ->withCount(['drivePackages as drive_ready_count' => fn ($q) => $q->whereHas('files')->where('status', 'ready'), 'drivePackages as drive_draft_count' => fn ($q) => $q->whereHas('files')->where('status', 'draft')->when($team && ! $user->isSuperAdmin(), fn ($q) => $q->whereRaw('1 = 0'))])
            ->latest()
            ->get();

        $accounts = null;
        $editingAccount = null;
        $accountSearch = is_string($request->query('account_q')) ? mb_substr(trim($request->query('account_q')), 0, 120) : '';
        if ($activeTab === 'settings' && $request->user()->isSuperAdmin()) {
            $accounts = User::query()->when($accountSearch !== '', fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', '%'.$accountSearch.'%')->orWhere('email', 'like', '%'.$accountSearch.'%')))
                ->orderByDesc('is_active')->orderBy('name')->paginate(12, ['id', 'name', 'email', 'role', 'is_active'], 'accounts_page')->withQueryString();
            if (old('_method') === 'PUT' && filter_var(old('account_id'), FILTER_VALIDATE_INT)) {
                $editingAccount = User::find(old('account_id'));
            }
        }

        $clock = CarbonImmutable::now('Asia/Jakarta');
        $today = $clock->startOfDay();
        $period = $request->query('period');
        $calendarMonth = is_string($period) && preg_match('/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/D', $period)
            ? CarbonImmutable::createFromFormat('!Y-m', $period, 'Asia/Jakarta')
            : $today->startOfMonth();
        $gridStart = $calendarMonth->startOfWeek(CarbonImmutable::MONDAY);
        $gridEnd = $calendarMonth->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);

        $showCalendar = $activeTab === 'calendar';
        $showSummary = $activeTab === 'overview';
        $calendarPlans = ($showCalendar || $showSummary) ? ContentPlan::query()
            ->whereIn('brand_id', $brands->modelKeys())
            ->where('posting_date', '>=', ($showCalendar ? $gridStart : $calendarMonth)->toDateString())
            ->where('posting_date', '<', ($showCalendar ? $gridEnd->addDay() : $calendarMonth->addMonth())->toDateString())
            ->with($team ? ['brand.contentTypes', 'teamWorkflow'] : ['brand.contentTypes'])
            ->orderBy('posting_date')
            ->orderBy('posting_time')
            ->orderBy('id')
            ->get()
            ->map(fn (ContentPlan $plan) => [
                'id' => $plan->id,
                'brand_id' => $plan->brand_id,
                'brand' => $plan->brand->name,
                'brand_logo_url' => $plan->brand->logoUrl(),
                'brand_initials' => $plan->brand->initials(),
                'headline' => $plan->headline,
                'date' => $plan->posting_date->toDateString(),
                'time' => $plan->posting_time ? substr((string) $plan->posting_time, 0, 5) : '',
                'type' => $plan->type_label,
                'is_made' => $plan->is_made,
                ...($team ? $this->teamCalendarData($plan, $user, $clock) : []),
                'platforms' => collect($plan->platforms)->filter()->keys()->values()->all(),
                'preview_url' => route($team ? 'contents.detail' : 'contents.preview', $plan),
                'detail_url' => route('contents.detail', $plan),
                'workspace_url' => $user->can('view', $plan->brand) ? route('brands.workspace', [
                    'brand' => $plan->brand_id,
                    'year' => $plan->posting_date->year,
                    'month' => $plan->posting_date->month,
                ]) : null,
            ]) : collect();
        $plansByDate = $calendarPlans->groupBy('date');
        $calendarDays = collect();
        for ($date = $gridStart; $showCalendar && $date->lte($gridEnd); $date = $date->addDay()) {
            $calendarDays->push([
                'date' => $date,
                'plans' => $plansByDate->get($date->toDateString(), collect()),
            ]);
        }
        $monthPlans = $calendarPlans->filter(fn (array $plan) => str_starts_with($plan['date'], $calendarMonth->format('Y-m')));
        $calendarStats = [
            'total' => $monthPlans->count(),
            'made' => $monthPlans->where('is_made', true)->count(),
            'remaining' => $monthPlans->where('is_made', false)->count(),
        ];

        $nextCalendarMonth = $calendarMonth->addMonth();
        $canShowNextMonth = $showCalendar && $nextCalendarMonth->year <= 2100;
        $nextCalendarPlans = $canShowNextMonth
            ? ContentPlan::query()->whereIn('brand_id', $brands->modelKeys())
                ->forMonth($nextCalendarMonth->year, $nextCalendarMonth->month)
                ->with($team ? ['brand.contentTypes', 'teamWorkflow'] : ['brand.contentTypes'])->orderBy('posting_date')->orderBy('posting_time')->get()
                ->map(fn (ContentPlan $plan) => [
                    'brand_id' => $plan->brand_id, 'brand' => $plan->brand->name,
                    'date' => $plan->posting_date->toDateString(), 'headline' => $plan->headline,
                    'type' => $plan->type_label, 'is_made' => $plan->is_made,
                    ...($team ? $this->teamCalendarData($plan, $user, $clock) : []),
                    'platforms' => collect($plan->platforms)->filter()->keys()->values()->all(),
                ])
            : collect();
        $nextCalendarDays = collect();
        if ($canShowNextMonth) {
            for ($date = $nextCalendarMonth->startOfWeek(CarbonImmutable::MONDAY); $date->lte($nextCalendarMonth->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)); $date = $date->addDay()) {
                $nextCalendarDays->push($date);
            }
        }
        $calendarHolidays = $showCalendar ? $holidays->between($gridStart, $canShowNextMonth ? $nextCalendarDays->last() : $gridEnd) : [];
        $holidaySource = config("calendar_holidays.sources.{$calendarMonth->year}");

        $studioPlans = $monthPlans->values();
        $studioTodayPlans = $showSummary ? ContentPlan::query()
            ->whereIn('brand_id', $brands->modelKeys())
            ->where('posting_date', '>=', $today->toDateString())
            ->where('posting_date', '<', $today->addDay()->toDateString())
            ->when($activeTab === 'overview', fn ($query) => $query->with($team ? ['brand:id,name', 'teamWorkflow'] : ['brand:id,name']))
            ->orderBy('posting_time')
            ->orderBy('id')
            ->get(['id', 'headline', 'posting_date', 'posting_time', 'brand_id', 'is_made'])
            ->map(fn (ContentPlan $plan) => [
                'headline' => $plan->headline,
                'time' => $plan->posting_time ? substr((string) $plan->posting_time, 0, 5) : '',
                'elapsed' => $plan->posting_time && substr($plan->posting_time, 0, 5) < $clock->format('H:i'),
                'is_made' => $plan->is_made,
                'detail_url' => route('contents.detail', $plan),
                'preview_url' => route($team ? 'contents.detail' : 'contents.preview', $plan),
                ...($activeTab === 'overview' ? ['brand' => $plan->brand->name] : []),
                ...($team && $activeTab === 'overview' ? $this->teamCalendarData($plan, $user, $clock) : []),
            ]) : collect();
        $studioWeeks = collect(range(1, (int) ceil($calendarMonth->daysInMonth / 7)))
            ->map(function (int $week) use ($studioPlans, $calendarMonth, $team): array {
                $start = ($week - 1) * 7 + 1;
                $end = min($week * 7, $calendarMonth->daysInMonth);
                $plans = $studioPlans->filter(fn (array $plan) => (int) substr($plan['date'], 8, 2) >= $start && (int) substr($plan['date'], 8, 2) <= $end);

                return [
                    'start' => $start,
                    'end' => $end,
                    'count' => $plans->count(),
                    'completed' => ($team ? $plans->where('stage', 'published') : $plans->where('is_made', true))->count(),
                ];
            });

        $driveData = in_array($activeTab, ['drive', 'upload'], true) ? $drive->data($request) : [];
        $teamData = $team && in_array($activeTab, ['space', 'overview'], true) ? app(TeamDashboard::class)->data($request, $activeTab) : [];
        if (! $team && $activeTab === 'overview' && $user->isSuperAdmin()) {
            $teamData['teamRoster'] = User::select('id', 'name', 'role', 'is_active')->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (User $person): array => ['person' => $person]);
        }

        return view('brands.index', [...compact('brands', 'today', 'calendarMonth', 'calendarPlans', 'calendarDays', 'calendarStats', 'studioPlans', 'studioTodayPlans', 'studioWeeks', 'nextCalendarMonth', 'canShowNextMonth', 'nextCalendarPlans', 'nextCalendarDays', 'calendarHolidays', 'holidaySource', 'accounts', 'editingAccount', 'accountSearch', 'team', 'tabs', 'activeTab'), ...$driveData, ...$teamData]);
    }

    private function teamCalendarData(ContentPlan $plan, User $user, CarbonImmutable $clock): array
    {
        $stage = $plan->teamStage();
        $work = $plan->teamWorkflow;
        $date = $plan->posting_date->toDateString();
        $owned = $work && match ($user->role) {
            'copywriter' => $work->writer_id === $user->id,
            'pic' => $work->producer_id === $user->id,
            'uploader' => $work->uploader_id === $user->id,
            default => false,
        };

        return [
            'stage' => $stage,
            'stage_label' => $work?->revision_reason ? ($stage === 'brief' ? 'Revisi brief' : 'Revisi materi') : TeamWorkflow::LABELS[$stage],
            'mine' => $owned,
            'is_made' => $stage === 'published',
            'is_late' => $stage !== 'published' && ($date < $clock->toDateString()
                || ($date === $clock->toDateString() && $plan->posting_time && substr($plan->posting_time, 0, 5) < $clock->format('H:i'))),
        ];
    }

    public function store(StoreBrandRequest $request): RedirectResponse
    {
        $uploadedKey = null;

        try {
            $brand = DB::transaction(function () use ($request, &$uploadedKey): Brand {
                $name = (string) $request->string('name')->trim();
                $brand = $request->user()->brands()->create([
                    'name' => $name,
                    'slug' => Brand::uniqueSlugFor($request->user(), $name),
                ]);

                if ($request->hasFile('logo')) {
                    $uploadedKey = $this->media->storeBrandLogo($request->user(), $request->file('logo'));
                    $brand->update(['logo_path' => $uploadedKey]);
                }

                return $brand;
            });
        } catch (Throwable $exception) {
            if ($uploadedKey) {
                rescue(fn () => $this->media->deleteObject($uploadedKey), report: true);
            }
            report($exception);

            return back()->withInput($request->except('logo'))->withErrors(['logo' => 'Brand gagal disimpan. Silakan coba lagi.']);
        }

        return redirect()->route('brands.index', ['tab' => 'brand'])->with('success', "Brand {$brand->name} berhasil dibuat.");
    }

    public function update(UpdateBrandRequest $request, Brand $brand): RedirectResponse
    {
        $newKey = null;
        $oldKey = $brand->logo_path;
        $removeLogo = $request->boolean('remove_logo');

        try {
            if ($request->hasFile('logo')) {
                $newKey = $this->media->replaceBrandLogo($brand, $request->file('logo'));
            }

            DB::transaction(function () use ($request, $brand, $newKey, $removeLogo, $oldKey): void {
                $name = (string) $request->string('name')->trim();
                $brand->update([
                    'name' => $name,
                    'slug' => Brand::uniqueSlugFor($brand->user, $name, $brand),
                    'logo_path' => $newKey ?: ($removeLogo ? null : $brand->logo_path),
                ]);
                if ($oldKey && ($newKey || $removeLogo)) {
                    $this->cleanup->queue([$oldKey]);
                }
            });
        } catch (Throwable $exception) {
            if ($newKey) {
                rescue(fn () => $this->media->deleteObject($newKey), report: true);
            }
            report($exception);

            return back()->withInput($request->except('logo'))->withErrors(['logo' => 'Brand gagal diperbarui. Silakan coba lagi.']);
        }

        return back()->with('success', 'Brand berhasil diperbarui.');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        $this->authorize('delete', $brand);

        try {
            $deleted = DB::transaction(function () use ($brand): bool {
                $brand = Brand::lockForUpdate()->findOrFail($brand->id);
                $plans = $brand->contentPlans()->withTrashed()->lockForUpdate()->with('images', 'teamWorkflow')->get();
                if ($plans->contains(fn (ContentPlan $plan) => $plan->requiresArchive())) {
                    return false;
                }
                $this->cleanup->queue(DriveFile::whereHas('package', fn ($query) => $query->where('brand_id', $brand->id))->pluck('path')->all(), 'drive');
                $this->cleanup->queue([$brand->logo_path, ...$plans->flatMap(fn ($plan) => $plan->images->pluck('file_path'))->all()]);
                // Remove packages before MySQL cascades through their folders and planner links.
                $brand->drivePackages()->delete();
                $brand->delete();

                return true;
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['brand' => 'Brand gagal dihapus dari penyimpanan.']);
        }

        if (! $deleted) {
            return back()->withErrors(['brand' => 'Brand masih menyimpan jadwal berproses, arsip, atau paket terkait. Riwayat dan file dipertahankan.']);
        }

        return redirect()->route('brands.index', ['tab' => 'brand'])->with('success', 'Brand beserta semua kontennya telah dihapus.');
    }
}
