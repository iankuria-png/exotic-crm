<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Services\Collections\CollectionAccessService;
use App\Services\Collections\CollectionActivationSlaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class CollectionActivationSlaController extends Controller
{
    public function __invoke(Request $request, CollectionAccessService $access, CollectionActivationSlaService $report)
    {
        abort_unless(config('collection.workspace_enabled') && Schema::hasTable('collection_accounts'), 404);
        $input = $request->validate([
            'period' => 'sometimes|required|in:today,week,month,custom',
            'date_from' => 'required_if:period,custom|nullable|date_format:Y-m-d',
            'date_to' => 'required_if:period,custom|nullable|date_format:Y-m-d|after_or_equal:date_from',
            'platform_id' => 'nullable|integer|min:1',
            'account_id' => 'nullable|uuid',
        ]);
        $accounts = $access->accountIdsForView($request->user(), isset($input['platform_id']) ? (int) $input['platform_id'] : null, $input['account_id'] ?? null);

        return response()->json($report->report($accounts, $input))->header('Cache-Control', 'private, no-store');
    }
}
