<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContentPlanRequest;
use App\Http\Requests\UpdateContentPlanRequest;
use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\ContentType;
use App\Models\TeamWorkflow;
use App\Services\MediaCleanupService;
use App\Services\MediaStorageService;
use App\Services\RichTextSanitizer;
use App\Services\TeamWork;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ContentPlanController extends Controller
{
    public function __construct(
        private readonly RichTextSanitizer $sanitizer,
        private readonly MediaStorageService $media,
        private readonly MediaCleanupService $cleanup,
        private readonly TeamWork $teamWork,
    ) {}

    public function store(StoreContentPlanRequest $request, Brand $brand): RedirectResponse
    {
        $uploadedKeys = [];

        try {
            $contentPlan = DB::transaction(function () use ($request, $brand, &$uploadedKeys): ContentPlan {
                $validated = $request->validated();
                $contentType = ContentType::resolveFor($brand, $validated['type'], $validated['new_type'] ?? null);
                $validated['type'] = $contentType->slug;
                $contentPlan = $brand->contentPlans()->create($this->payload($validated));
                if (TeamWorkflow::enabled()) {
                    $contentPlan->teamWorkflow()->create([
                        'writer_id' => $request->user()->role === 'copywriter' ? $request->user()->id : null,
                    ]);
                }

                foreach ($request->file('images', []) as $sortOrder => $file) {
                    $metadata = $this->media->storeContentImage($contentPlan, $file, $sortOrder);
                    $uploadedKeys[] = $metadata['file_path'];
                    $contentPlan->images()->create($metadata);
                }

                return $contentPlan;
            });
        } catch (Throwable $exception) {
            foreach ($uploadedKeys as $key) {
                rescue(fn () => $this->media->deleteObject($key), report: true);
            }
            report($exception);

            return back()->withInput($request->except('images'))->withErrors([
                'images' => 'Upload media gagal sehingga konten tidak disimpan. Periksa koneksi penyimpanan lalu coba lagi.',
            ]);
        }

        return redirect()->to($this->workspaceUrl($brand, $contentPlan))
            ->with('success', 'Konten berhasil ditambahkan.');
    }

    public function update(UpdateContentPlanRequest $request, ContentPlan $contentPlan): RedirectResponse
    {
        $contentPlan->load('images', 'brand');
        $uploadedKeys = [];
        $uploadedMetadata = [];
        $retainedIds = collect($request->input('retain_images', []))->map(fn ($id) => (int) $id);
        $removedImages = $contentPlan->images->whereNotIn('id', $retainedIds);

        try {
            $sortOrder = $retainedIds->count();
            foreach ($request->file('images', []) as $file) {
                $metadata = $this->media->storeContentImage($contentPlan, $file, $sortOrder++);
                $uploadedKeys[] = $metadata['file_path'];
                $uploadedMetadata[] = $metadata;
            }

            DB::transaction(function () use ($request, $contentPlan, $retainedIds, $removedImages, $uploadedMetadata): void {
                $work = null;
                if (TeamWorkflow::enabled()) {
                    $locked = ContentPlan::lockForUpdate()->findOrFail($contentPlan->id);
                    $this->authorize('update', $locked);
                    if ((int) ($locked->teamWorkflow?->version ?? 0) !== $request->integer('workflow_version')) {
                        throw ValidationException::withMessages(['workflow' => 'Brief sudah diubah. Salin perubahan yang masih diperlukan lalu muat ulang sebelum menyimpan.']);
                    }
                    $work = $locked->teamWorkflow;
                }
                $validated = $request->validated();
                $contentType = ContentType::resolveFor(
                    $contentPlan->brand,
                    $validated['type'],
                    $validated['new_type'] ?? null,
                );
                $validated['type'] = $contentType->slug;
                $previousSchedule = $contentPlan->formatted_schedule;
                $contentPlan->fill($this->payload($validated));
                $scheduleChanged = $work && $contentPlan->isDirty(['posting_date', 'posting_time']);
                if ($scheduleChanged) {
                    $this->teamWork->syncDeadlines($work, $contentPlan, $request->boolean('confirm_manual_deadlines'));
                }
                $contentPlan->save();
                if ($work) {
                    $work->version++;
                    $work->save();
                }
                if ($scheduleChanged) {
                    $this->teamWork->retirePreviousReminders($work->setRelation('plan', $contentPlan));
                    $this->teamWork->record($work, $request->user(), 'schedule', ['previous' => $previousSchedule, 'new' => $contentPlan->formatted_schedule]);
                    foreach (array_unique(array_filter([$work->writer_id, $work->producer_id, $work->uploader_id])) as $id) {
                        $this->teamWork->notice($work, $id, 'schedule:'.$work->version, 'Jadwal tayang berubah');
                    }
                }

                foreach ($removedImages as $image) {
                    $image->delete();
                }
                $this->cleanup->queue($removedImages->pluck('file_path')->all());

                foreach ($contentPlan->images->whereIn('id', $retainedIds)->values() as $sortOrder => $image) {
                    $image->update(['sort_order' => $sortOrder]);
                }

                foreach ($uploadedMetadata as $metadata) {
                    $contentPlan->images()->create($metadata);
                }
            });
        } catch (Throwable $exception) {
            foreach ($uploadedKeys as $key) {
                rescue(fn () => $this->media->deleteObject($key), report: true);
            }
            if ($exception instanceof AuthorizationException || $exception instanceof HttpExceptionInterface) {
                throw $exception;
            }
            if ($exception instanceof ValidationException) {
                return redirect()->to($this->workspaceUrl($contentPlan->brand, $contentPlan))
                    ->withInput($request->except('images'))->withErrors($exception->errors());
            }

            report($exception);

            return back()->withInput($request->except('images'))->withErrors([
                'images' => 'Upload media gagal sehingga perubahan konten dibatalkan. Silakan coba lagi.',
            ]);
        }

        return redirect()->to($this->workspaceUrl($contentPlan->brand, $contentPlan))
            ->with('success', 'Konten berhasil diperbarui.');
    }

    public function destroy(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('delete', $contentPlan);
        $contentPlan->load('images', 'brand');
        $brand = $contentPlan->brand;

        try {
            $archived = DB::transaction(function () use ($contentPlan, $request): bool {
                $locked = ContentPlan::lockForUpdate()->findOrFail($contentPlan->id);
                $locked->drivePackages()->lockForUpdate()->get(['id']);
                if ($locked->requiresArchive()) {
                    $locked->delete();
                    if ($work = $locked->teamWorkflow) {
                        $work->increment('version');
                        $this->teamWork->record($work, $request->user(), 'archive', ['stage' => $work->stage]);
                        DB::table('team_notices')->where('team_workflow_id', $work->id)->whereNull('read_at')
                            ->where('source_key', 'like', '%:due:%')->update(['read_at' => now()]);
                    }

                    return true;
                }
                $this->cleanup->queue($locked->images()->pluck('file_path')->all());
                $locked->forceDelete();

                return false;
            }, attempts: 3);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['content' => 'Konten gagal dihapus dari penyimpanan.']);
        }

        if ($archived) {
            return redirect()->route('contents.archive', $brand)->with('success', 'Jadwal diarsipkan. Tugas, riwayat, paket dan file tetap tersimpan.');
        }

        return redirect()->route('brands.workspace', $brand)->with('success', 'Konten berhasil dihapus.');
    }

    public function archive(Request $request, Brand $brand)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $plans = $brand->contentPlans()->onlyTrashed()->with('teamWorkflow')
            ->orderByDesc('deleted_at')->orderByDesc('id')->paginate(20);

        return view('contents.archive', compact('brand', 'plans'));
    }

    public function restore(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('delete', $contentPlan);
        DB::transaction(function () use ($request, $contentPlan): void {
            $locked = ContentPlan::onlyTrashed()->lockForUpdate()->findOrFail($contentPlan->id);
            $locked->restore();
            if ($work = $locked->teamWorkflow) {
                $work->increment('version');
                $this->teamWork->record($work, $request->user(), 'restore', ['stage' => $work->stage]);
            }
        });

        return redirect()->to($this->workspaceUrl($contentPlan->brand, $contentPlan))->with('success', 'Jadwal dipulihkan dengan riwayat dan materi sebelumnya.');
    }

    private function payload(array $validated): array
    {
        return [
            'posting_date' => $validated['posting_date'],
            'posting_time' => $validated['posting_time'] ?? null,
            'type' => $validated['type'],
            'platforms' => array_map(static fn ($enabled): bool => in_array($enabled, [true, 1, '1'], true), $validated['platforms']),
            'headline' => $validated['headline'],
            'detail_html' => $this->sanitizer->sanitize($validated['detail_html'] ?? null),
            'note_html' => $this->sanitizer->sanitize($validated['note_html'] ?? null),
            'document_link' => $validated['document_link'] ?? null,
        ];
    }

    private function workspaceUrl(Brand $brand, ContentPlan $contentPlan): string
    {
        return route('brands.workspace', [
            'brand' => $brand,
            'year' => $contentPlan->posting_date->year,
            'month' => $contentPlan->posting_date->month,
        ]);
    }
}
