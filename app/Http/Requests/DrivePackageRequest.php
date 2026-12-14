<?php

namespace App\Http\Requests;

use App\Models\ContentPlan;
use App\Services\DrivePlannerSelection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DrivePackageRequest extends DriveRequest
{
    private function brandId(): int
    {
        return $this->route('drivePackage')?->brand_id ?? $this->route('brand')->id;
    }

    public function rules(): array
    {
        return [
            'brand_id' => ['required', 'integer', Rule::in([$this->brandId()])],
            'planner_month' => ['required', 'string', 'regex:/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/D'],
            'content_plan_id' => ['required', 'integer', Rule::exists('content_plans', 'id')->where('brand_id', $this->brandId())->whereNull('deleted_at')],
            'folder_id' => ['nullable', 'integer', Rule::exists('drive_folders', 'id')->where('brand_id', $this->brandId())],
            'caption' => ['nullable', 'string', 'max:20000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $plan = ContentPlan::where('brand_id', $this->brandId())->find($this->integer('content_plan_id'));
            if ($plan && $plan->posting_date->format('Y-m') !== $this->input('planner_month')) {
                $validator->errors()->add('content_plan_id', 'Konten tidak berada di bulan yang dipilih. Pilih ulang konten planner.');
            }
        }];
    }

    public function packageData(): array
    {
        $plan = ContentPlan::where('brand_id', $this->brandId())->lockForUpdate()->findOrFail($this->validated('content_plan_id'));

        return [...$this->safe()->only(['content_plan_id', 'folder_id', 'caption']), ...DrivePlannerSelection::metadata($plan)];
    }

    public function messages(): array
    {
        return ['brand_id.in' => 'Brand harus sesuai lokasi Drive.', 'planner_month.required' => 'Pilih bulan planner.', 'content_plan_id.required' => 'Pilih konten dari planner terlebih dahulu.', 'content_plan_id.exists' => 'Konten planner tidak tersedia di brand ini.'];
    }
}
