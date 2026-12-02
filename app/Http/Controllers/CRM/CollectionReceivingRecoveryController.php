<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Services\Collections\CollectionReceivingRecoveryService;
use Illuminate\Http\Request;

class CollectionReceivingRecoveryController extends Controller
{
    public function dismiss(Request $request, string $incident, CollectionReceivingRecoveryService $service)
    {
        abort_unless(config('collection.workspace_enabled'), 404);
        $v = $request->validate(['expected_revision' => 'required|integer|min:1', 'expected_notice_key' => 'required|string|size:64', 'health_state' => 'required|string|max:64']);

        return response()->json($service->dismiss($request->user(), $incident, $v['expected_revision'], $v['expected_notice_key'], $v['health_state']));
    }

    public function preview(Request $request, string $incident, CollectionReceivingRecoveryService $service)
    {
        abort_unless(config('collection.workspace_enabled'), 404);
        $v = $request->validate(['expected_revision' => 'required|integer|min:1', 'mode' => 'required|in:resume,manual_24h']);

        return response()->json($service->preview($request->user(), $incident, $v['expected_revision'], $v['mode']));
    }

    public function recover(Request $request, string $incident, CollectionReceivingRecoveryService $service)
    {
        abort_unless(config('collection.workspace_enabled'), 404);
        $request->merge(['note' => trim((string) $request->input('note'))]);
        abort_unless(config('collection.workspace_enabled'), 404);
        $v = $request->validate(['expected_revision' => 'required|integer|min:1', 'expected_revision_set' => 'required|array|min:1',
            'expected_revision_set.*' => 'required|integer|min:1', 'mode' => 'required|in:resume,manual_24h', 'note' => 'required|string|min:5|max:500', 'idempotency_key' => 'required|uuid']);

        return response()->json($service->recover($request->user(), $incident, $v));
    }
}
