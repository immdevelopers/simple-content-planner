<?php

namespace App\Services;

use App\Models\DrivePackage;
use Illuminate\Support\Facades\Storage;

class DriveReadiness
{
    /** The same checks guide the Cam-Edit and protect the ready transition. */
    public function checks(DrivePackage $package, bool $forHandoff = false): array
    {
        $package->loadMissing('files');
        $assets = $package->files->where('kind', 'asset');
        $checks = [
            'assets' => ['label' => 'File utama ditambahkan', 'met' => $assets->isNotEmpty(), 'message' => 'Tambahkan file utama sebelum menandai siap publish.'],
        ];
        if ($package->type !== 'other') {
            $checks['caption'] = ['label' => 'Caption terisi', 'met' => trim((string) $package->caption) !== '', 'message' => 'Lengkapi caption sebelum menandai siap publish.'];
        }
        if ($package->type === 'video') {
            $checks['video'] = ['label' => 'Video utama & thumbnail tersedia', 'met' => $assets->contains(fn ($f) => str_starts_with($f->mime_type, 'video/')) && $package->files->contains('kind', 'thumbnail'), 'message' => 'Paket video memerlukan video utama dan thumbnail gambar.'];
        }
        if (in_array($package->type, ['carousel', 'single'], true)) {
            $checks['format'] = ['label' => 'Materi utama berupa gambar', 'met' => ! $assets->contains(fn ($f) => $f->previewType() !== 'image'), 'message' => 'Materi utama carousel/single harus gambar. Pindahkan file lain ke Pendukung.'];
        }
        if ($package->type === 'story') {
            $checks['format'] = ['label' => 'Materi Story berupa gambar atau video', 'met' => ! $assets->contains(fn ($f) => ! in_array($f->previewType(), ['image', 'video'], true)), 'message' => 'Materi utama Story harus gambar atau video. Pindahkan file lain ke Pendukung.'];
        }
        if ($package->type === 'carousel') {
            $checks['slides'] = ['label' => 'Minimal 2 slide gambar', 'met' => $assets->count() >= 2, 'message' => 'Carousel memerlukan minimal 2 slide gambar.'];
        }
        if ($forHandoff && $package->type === 'single') {
            $checks['single'] = ['label' => 'Satu gambar utama', 'met' => $assets->count() === 1, 'message' => 'Single memerlukan satu gambar utama. Pindahkan gambar tambahan ke Pendukung.'];
        }
        $checks['storage'] = ['label' => 'File tersimpan dan dapat diakses', 'met' => ! $package->files->contains(fn ($f) => ! Storage::disk('drive')->exists($f->path)), 'message' => 'Ada file yang tidak tersedia. Unggah kembali sebelum siap publish.'];

        return $checks;
    }
}
