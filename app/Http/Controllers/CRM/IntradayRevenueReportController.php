<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Services\IntradayRevenueReportService;
use App\Services\MarketAuthorizationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class IntradayRevenueReportController extends Controller
{
    public function __invoke(Request $request, IntradayRevenueReportService $reporting, MarketAuthorizationService $markets)
    {
        $markets->ensureRole($request->user(), ['admin', 'sub_admin', 'sales', 'field_sales']);
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d\TH:i:sP', 'ends_with:+03:00'],
            'to' => ['required', 'date_format:Y-m-d\TH:i:sP', 'ends_with:+03:00', 'after:from'],
            'compare_dates' => ['sometimes', 'array', 'max:4'],
            'compare_dates.*' => ['required', 'date_format:Y-m-d', 'distinct'],
            'country' => ['nullable', 'string', 'max:80'],
            'platform_id' => ['nullable', 'integer', 'min:1', 'exists:platforms,id'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'method' => ['nullable', 'string', 'max:80'],
            'category' => ['nullable', Rule::in(IntradayRevenueReportService::CATEGORIES)],
        ]);
        $markets->ensureRequestedPlatformIsAccessible($request);

        return response()->json($reporting->report($validated, $request->user()))->header('Cache-Control', 'private, no-store');
    }
}
