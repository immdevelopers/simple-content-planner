<?php

namespace App\Http\Controllers;

use App\Models\ContentPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContentPlanStatusController extends Controller
{
    public function __invoke(Request $request, ContentPlan $contentPlan): JsonResponse|RedirectResponse
    {
        $this->authorize('toggleStatus', $contentPlan);
        $request->validate(['is_made' => ['sometimes', 'required', 'boolean']]);
        $made = DB::transaction(function () use ($request, $contentPlan): bool {
            $plan = ContentPlan::lockForUpdate()->findOrFail($contentPlan->id);
            // Explicit intent is safe to retry and cannot undo another Cam-Edit's confirmation.
            $plan->update(['is_made' => $request->has('is_made') ? $request->boolean('is_made') : ! $plan->is_made]);

            return $plan->is_made;
        });

        if ($request->expectsJson()) {
            return response()->json(['is_made' => $made]);
        }

        return back()->with('success', $made
            ? 'Konten ditandai sudah dibuat.'
            : 'Status konten dikembalikan ke belum dibuat.');
    }
}
