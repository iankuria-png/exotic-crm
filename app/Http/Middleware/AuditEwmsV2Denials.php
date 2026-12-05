<?php

namespace App\Http\Middleware;

use App\Services\Ewms\EwmsKpiAccess;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class AuditEwmsV2Denials
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! EwmsKpiAccess::isV2Request($request)) {
            return $next($request);
        }

        $response = $next($request);
        $status = $response->getStatusCode();
        if ($status >= 400) {
            $requestId = $request->attributes->get(AttachRequestId::ATTRIBUTE) ?? (string) Str::uuid();
            try {
                DB::table('ewms_v2_denied_reads')->insert([
                    'endpoint' => $request->path(),
                    'contract' => EwmsKpiAccess::V2_CONTRACT,
                    'status' => $status,
                    'request_id' => $requestId,
                    'created_at' => CarbonImmutable::now('UTC')->toDateTimeString(),
                ]);
            } catch (Throwable $exception) {
                Log::warning('EWMS v2 denial could not be audited.', [
                    'request_id' => $requestId,
                    'exception_class' => get_class($exception),
                    'http_status' => $status,
                ]);
            }
            $response->headers->set(AttachRequestId::HEADER, $requestId);
        }
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
