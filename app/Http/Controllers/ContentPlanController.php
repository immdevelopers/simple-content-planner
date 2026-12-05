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
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class ContentPlanController extends Controller
{
    public function __construct(
        private readonly RichTextSanitizer $sanitizer,
        private readonly MediaStorageService $media,
        private readonly MediaCleanupService $cleanup,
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
                if (TeamWorkflow::enabled()) {
                    $locked = ContentPlan::lockForUpdate()->findOrFail($contentPlan->id);
                    $this->authorize('update', $locked);
                    if ((int) ($locked->teamWorkflow?->version ?? 0) !== $request->integer('workflow_version')) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['workflow' => 'Brief sudah diubah. Salin perubahan yang masih diperlukan lalu muat ulang sebelum menyimpan.']);
                    }
                    $locked->teamWorkflow?->increment('version');
                }
                $validated = $request->validated();
                $contentType = ContentType::resolveFor(
                    $contentPlan->brand,
                    $validated['type'],
                    $validated['new_type'] ?? null,
                );
                $validated['type'] = $contentType->slug;
                $contentPlan->update($this->payload($validated));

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
            report($exception);

            if ($exception instanceof \Illuminate\Auth\Access\AuthorizationException || $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $exception;
            }
            if ($exception instanceof \Illuminate\Validation\ValidationException) {
                return back()->withInput($request->except('images'))->withErrors($exception->errors());
            }

            return back()->withInput($request->except('images'))->withErrors([
                'images' => 'Upload media gagal sehingga perubahan konten dibatalkan. Silakan coba lagi.',
            ]);
        }

        $pending = $this->cleanup->flush();

        return redirect()->to($this->workspaceUrl($contentPlan->brand, $contentPlan))
            ->with($pending ? 'status' : 'success', $pending
                ? 'Konten berhasil diperbarui. Beberapa file lama masih menunggu pembersihan.'
                : 'Konten berhasil diperbarui.');
    }

    public function destroy(ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('delete', $contentPlan);
        $contentPlan->load('images', 'brand');
        $brand = $contentPlan->brand;

        try {
            DB::transaction(function () use ($contentPlan): void {
                $this->cleanup->queue($contentPlan->images->pluck('file_path')->all());
                $contentPlan->delete();
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['content' => 'Konten gagal dihapus dari penyimpanan.']);
        }

        $pending = $this->cleanup->flush();

        return redirect()->route('brands.workspace', $brand)->with($pending ? 'status' : 'success', $pending
            ? 'Konten berhasil dihapus. Beberapa file masih menunggu pembersihan.'
            : 'Konten berhasil dihapus.');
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
