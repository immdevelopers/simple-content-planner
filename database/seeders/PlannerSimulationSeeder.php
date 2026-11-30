<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Explicit, repeatable demo data; does not alter the existing brand workspaces. */
class PlannerSimulationSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'admin@imm.local')->firstOrFail();
        $month = CarbonImmutable::now('Asia/Jakarta')->startOfMonth();
        $brands = [
            ['Aruna Coffee', 'kopi lokal', 'seduh kopi', 'barista'],
            ['Nara Skincare', 'serum harian', 'rutinitas skincare', 'formulator'],
            ['Rona Studio', 'foto produk', 'menata pencahayaan', 'fotografer'],
            ['Bumi Living', 'dekorasi rumah', 'menata sudut rumah', 'desainer'],
            ['Kala Apparel', 'koleksi daily wear', 'memadukan outfit', 'stylist'],
            ['Rasa Nusantara', 'menu rumahan', 'menyajikan makanan', 'chef'],
            ['Tempo Fitness', 'kelas kebugaran', 'latihan pemula', 'coach'],
            ['Karsa Digital', 'layanan kreatif', 'merancang kampanye', 'strategist'],
            ['Awan Travel', 'paket perjalanan', 'merencanakan liburan', 'travel planner'],
            ['Tunas Garden', 'tanaman indoor', 'merawat tanaman', 'gardener'],
        ];
        $times = ['08:00', '10:00', '12:30', '16:00', '18:30', '20:00'];
        DB::transaction(function () use ($user, $month, $brands, $times) {
            foreach ($brands as $index => [$name, $product, $activity, $team]) {
                $brand = Brand::firstOrCreate(['user_id' => $user->id, 'slug' => 'demo-'.Str::slug($name)], [
                    'name' => $name.' · Demo',
                ]);
                if ($brand->name === 'Demo · '.$name) {
                    $brand->update(['name' => $name.' · Demo']);
                }
                $headlines = [
                    "Kenali {$name}: cerita di balik brand", "Pilihan minggu ini: {$product}",
                    "3 tips {$activity}", "Di balik layar bersama {$team}",
                    "Cerita pelanggan {$name}", "Tanya jawab seputar {$product}",
                    "Sebelum memilih {$product}, cek ini", "Panduan praktis {$activity}",
                    "Sehari bersama tim {$name}", "Penawaran spesial {$product}",
                    "Nilai yang kami jaga di {$name}", "Inspirasi dari komunitas {$name}",
                    "Checklist sebelum {$activity}", "Catat jadwal sesi live {$name}",
                    "Rangkuman bulan ini bersama {$name}",
                ];
                foreach ([$month, $month->addMonth()] as $period) {
                    foreach ($headlines as $number => $headline) {
                        $day = ($number * 2 + $index % ($period->daysInMonth === 30 ? 2 : 3)) % $period->daysInMonth + 1;
                        $date = $period->day($day);
                        $type = ContentPlan::TYPES[$number % 3];
                        $brand->contentPlans()->whereDate('posting_date', $date->toDateString())->firstOrCreate([
                            'headline' => $headline,
                        ], [
                            'posting_date' => $date->toDateString(),
                            'posting_time' => $times[($index + $number) % count($times)], 'type' => $type,
                            'platforms' => ['instagram' => true, 'tiktok' => $type === 'reels'],
                            'detail_html' => '<p><strong>Hook:</strong> '.e($headline).'.</p><p><strong>Angle:</strong> Tampilkan manfaat '.e($product).' melalui cerita yang dekat dengan keseharian audiens.</p><ul><li>Opening: tampilkan masalah atau kebutuhan utama.</li><li>Isi: demonstrasi, proses, dan hasil secara singkat.</li><li>Penutup: ajak audiens menyimpan konten atau bertanya di komentar.</li></ul>',
                            'note_html' => '<p>DATA SIMULASI · '.e($name).' · '.e($period->locale('id')->translatedFormat('F Y')).'</p><p>PIC produksi: koordinasi dengan '.e($team).'. Siapkan shot list, cek materi, dan lakukan review sebelum tayang.</p>',
                            'is_made' => $date->lt(CarbonImmutable::today('Asia/Jakarta')) ? $number % 4 !== 0 : $number % 5 === 0,
                        ]);
                    }
                }
            }
        });
        $this->call(PlannerSimulationLogoSeeder::class);
        $this->command?->info('Simulasi siap: 10 brand demo × 15 konten × 2 bulan = 300 planner. Data lama dipertahankan.');
    }
}
