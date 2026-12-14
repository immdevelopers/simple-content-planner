<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use App\Rules\PasswordByteLimit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class ContentPlannerSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('CONTENT_PLANNER_ADMIN_EMAIL');
        $password = env('CONTENT_PLANNER_ADMIN_PASSWORD');
        if (app()->isProduction()) {
            if (User::query()->where('role', 'super_admin')->where('is_active', true)->exists()) {
                return;
            }
            $valid = Validator::make(['email' => $email, 'password' => $password], [
                'email' => ['required', 'email', 'not_in:admin@imm.local,admin@example.com'],
                'password' => ['required', 'string', 'max:72', new PasswordByteLimit, Password::defaults()],
            ])->passes();
            if (! $valid) {
                throw new \RuntimeException('Konfigurasikan email dan password Super Admin produksi yang sah sebelum menjalankan seeder.');
            }
        }
        $user = User::query()->firstOrCreate(
            ['email' => $email ?: 'admin@imm.local'],
            [
                'name' => env('CONTENT_PLANNER_ADMIN_NAME') ?: 'IMM Local Admin',
                'password' => Hash::make($password ?: 'password'),
                'email_verified_at' => now(),
                'is_active' => true,
                'role' => 'super_admin',
            ],
        );
        if (app()->isProduction()) {
            if (! $user->isSuperAdmin() || ! $user->is_active) {
                throw new \RuntimeException('Alamat Super Admin produksi sudah dipakai akun lain.');
            }

            return;
        }

        $monthStart = now('Asia/Jakarta')->startOfMonth();
        $samples = [
            ['Invitationery', 'Product Launch Invitation', 'carousel', ['instagram' => true, 'tiktok' => false], 2, '09:00', true],
            ['Invitto', 'Behind the Scene Produksi', 'reels', ['instagram' => true, 'tiktok' => true], 5, '18:30', false],
            ['Printfy Id', 'Promo Payday', 'single', ['instagram' => false, 'tiktok' => true], 9, '12:30', false],
        ];

        foreach ($samples as [$brandName, $headline, $type, $platforms, $dayOffset, $time, $made]) {
            $brand = Brand::query()->firstOrCreate(
                ['user_id' => $user->id, 'slug' => Str::slug($brandName)],
                ['name' => $brandName],
            );

            ContentPlan::query()->firstOrCreate(
                ['brand_id' => $brand->id, 'headline' => $headline],
                [
                    'posting_date' => $monthStart->copy()->addDays($dayOffset),
                    'posting_time' => $time,
                    'type' => $type,
                    'platforms' => $platforms,
                    'detail_html' => '<p>Konsep utama untuk '.$headline.'.</p><ul><li>Hook</li><li>Value</li><li>Call to action</li></ul>',
                    'note_html' => '<p>Siapkan aset dan approval sebelum jadwal tayang.</p>',
                    'is_made' => $made,
                ],
            );
        }
    }
}
