<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBrandRequest;
use App\Http\Requests\UpdateBrandRequest;
use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\DriveFile;
use App\Models\User;
use App\Services\DriveBrowser;
use App\Services\IndonesianHolidays;
use App\Services\MediaCleanupService;
use App\Services\MediaStorageService;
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
        $brands = Brand::query()
            ->withCount('contentPlans', 'drivePackages', 'driveFolders')
            ->withCount(['drivePackages as drive_ready_count' => fn ($q) => $q->whereHas('files')->where('status', 'ready'), 'drivePackages as drive_draft_count' => fn ($q) => $q->whereHas('files')->where('status', 'draft')])
            ->latest()
            ->get();

        $accounts = null;
        $editingAccount = null;
        $accountSearch = is_string($request->query('account_q')) ? mb_substr(trim($request->query('account_q')), 0, 120) : '';
        if ($request->user()->isSuperAdmin()) {
            $accounts = User::query()->when($accountSearch !== '', fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', '%'.$accountSearch.'%')->orWhere('email', 'like', '%'.$accountSearch.'%')))
                ->orderByDesc('is_active')->orderBy('name')->paginate(12, ['id', 'name', 'email', 'role', 'is_active'], 'accounts_page')->withQueryString();
            if (old('_method') === 'PUT' && filter_var(old('account_id'), FILTER_VALIDATE_INT)) {
                $editingAccount = User::find(old('account_id'));
            }
        }

        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $period = $request->query('period');
        $calendarMonth = is_string($period) && preg_match('/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/D', $period)
            ? CarbonImmutable::createFromFormat('!Y-m', $period, 'Asia/Jakarta')
            : $today->startOfMonth();
        $gridStart = $calendarMonth->startOfWeek(CarbonImmutable::MONDAY);
        $gridEnd = $calendarMonth->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);

        $calendarPlans = ContentPlan::query()
            ->whereIn('brand_id', $brands->modelKeys())
            ->whereDate('posting_date', '>=', $gridStart->toDateString())
            ->whereDate('posting_date', '<=', $gridEnd->toDateString())
            ->with('brand.contentTypes')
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
                'platforms' => collect($plan->platforms)->filter()->keys()->values()->all(),
                'preview_url' => route('contents.preview', $plan),
                'detail_url' => route('contents.detail', $plan),
                'workspace_url' => route('brands.workspace', [
                    'brand' => $plan->brand_id,
                    'year' => $plan->posting_date->year,
                    'month' => $plan->posting_date->month,
                ]),
            ]);
        $plansByDate = $calendarPlans->groupBy('date');
        $calendarDays = collect();
        for ($date = $gridStart; $date->lte($gridEnd); $date = $date->addDay()) {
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
        $canShowNextMonth = $nextCalendarMonth->year <= 2100;
        $nextCalendarPlans = $canShowNextMonth
            ? ContentPlan::query()->whereIn('brand_id', $brands->modelKeys())
                ->forMonth($nextCalendarMonth->year, $nextCalendarMonth->month)
                ->with('brand.contentTypes')->orderBy('posting_date')->orderBy('posting_time')->get()
                ->map(fn (ContentPlan $plan) => [
                    'brand_id' => $plan->brand_id, 'brand' => $plan->brand->name,
                    'date' => $plan->posting_date->toDateString(), 'headline' => $plan->headline,
                    'type' => $plan->type_label, 'is_made' => $plan->is_made,
                    'platforms' => collect($plan->platforms)->filter()->keys()->values()->all(),
                ])
            : collect();
        $nextCalendarDays = collect();
        if ($canShowNextMonth) {
            for ($date = $nextCalendarMonth->startOfWeek(CarbonImmutable::MONDAY); $date->lte($nextCalendarMonth->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)); $date = $date->addDay()) {
                $nextCalendarDays->push($date);
            }
        }
        $calendarHolidays = $holidays->between($gridStart, $canShowNextMonth ? $nextCalendarDays->last() : $gridEnd);
        $holidaySource = config("calendar_holidays.sources.{$calendarMonth->year}");

        $studioPlans = $monthPlans->values();
        $studioTodayPlans = ContentPlan::query()
            ->whereIn('brand_id', $brands->modelKeys())
            ->whereDate('posting_date', $today->toDateString())
            ->orderBy('posting_time')
            ->orderBy('id')
            ->get(['id', 'headline', 'posting_time'])
            ->map(fn (ContentPlan $plan) => [
                'headline' => $plan->headline,
                'time' => $plan->posting_time ? substr((string) $plan->posting_time, 0, 5) : '',
                'preview_url' => route('contents.preview', $plan),
            ]);
        $studioWeeks = collect(range(1, (int) ceil($calendarMonth->daysInMonth / 7)))
            ->map(function (int $week) use ($studioPlans, $calendarMonth): array {
                $start = ($week - 1) * 7 + 1;
                $end = min($week * 7, $calendarMonth->daysInMonth);

                return [
                    'start' => $start,
                    'end' => $end,
                    'count' => $studioPlans->filter(fn (array $plan) => (int) substr($plan['date'], 8, 2) >= $start && (int) substr($plan['date'], 8, 2) <= $end)->count(),
                ];
            });

        return view('brands.index', [...compact('brands', 'today', 'calendarMonth', 'calendarPlans', 'calendarDays', 'calendarStats', 'studioPlans', 'studioTodayPlans', 'studioWeeks', 'nextCalendarMonth', 'canShowNextMonth', 'nextCalendarPlans', 'nextCalendarDays', 'calendarHolidays', 'holidaySource', 'accounts', 'editingAccount', 'accountSearch'), ...$drive->data($request)]);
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

        $pending = $this->cleanup->flush();

        return back()->with($pending ? 'status' : 'success', $pending
            ? 'Brand berhasil diperbarui. Beberapa file lama masih menunggu pembersihan.'
            : 'Brand berhasil diperbarui.');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        $this->authorize('delete', $brand);
        $brand->load('contentPlans.images');

        try {
            DB::transaction(function () use ($brand): void {
                $this->cleanup->queue(DriveFile::whereHas('package', fn ($query) => $query->where('brand_id', $brand->id))->pluck('path')->all(), 'drive');
                $this->cleanup->queue([$brand->logo_path, ...$brand->contentPlans->flatMap(fn ($plan) => $plan->images->pluck('file_path'))->all()]);
                $brand->delete();
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['brand' => 'Brand gagal dihapus dari penyimpanan.']);
        }

        $pending = $this->cleanup->flush();

        return redirect()->route('brands.index', ['tab' => 'brand'])->with($pending ? 'status' : 'success', $pending
            ? 'Brand beserta kontennya telah dihapus. Beberapa file masih menunggu pembersihan.'
            : 'Brand beserta semua kontennya telah dihapus.');
    }
}
