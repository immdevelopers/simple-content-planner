<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\MediaStorageService;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Bundled, original vector marks for the ten simulated brands. */
class PlannerSimulationLogoSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'admin@imm.local')->firstOrFail();
        $slugs = ['aruna-coffee', 'nara-skincare', 'rona-studio', 'bumi-living', 'kala-apparel', 'rasa-nusantara', 'tempo-fitness', 'karsa-digital', 'awan-travel', 'tunas-garden'];
        $prefix = "brands/{$user->id}/logos/demo/";
        $disk = app(MediaStorageService::class)->disk();
        $updated = 0;

        foreach ($slugs as $slug) {
            $brand = $user->brands()->where('slug', 'demo-'.$slug)->first();
            if (! $brand || ($brand->logo_path && ! str_starts_with($brand->logo_path, $prefix))) {
                continue;
            }

            $contents = file_get_contents(resource_path('demo-brand-logos/'.$slug.'.svg'));
            if ($contents === false) {
                throw new RuntimeException('Logo simulasi tidak ditemukan: '.$slug);
            }
            $key = $prefix.$slug.'-'.substr(sha1($contents), 0, 12).'.svg';
            if (! $disk->exists($key) && ! $disk->put($key, $contents, ['ContentType' => 'image/svg+xml'])) {
                throw new RuntimeException('Logo simulasi gagal disimpan: '.$slug);
            }
            if ($brand->logo_path !== $key) {
                $brand->update(['logo_path' => $key]);
            }
            $updated++;
        }

        $this->command?->info("Logo siap untuk {$updated} brand simulasi.");
    }
}
