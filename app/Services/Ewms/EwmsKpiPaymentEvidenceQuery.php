<?php

namespace App\Services\Ewms;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use RuntimeException;

class EwmsKpiPaymentEvidenceQuery
{
    public const COLUMNS = ['payment_id', 'crm_user_id', 'platform_id', 'recorded_at', 'amount', 'currency', 'transaction_reference', 'status', 'reconciliation_state', 'resolution_code', 'is_reportable_success'];

    public function __construct(private readonly EwmsEvidenceConnection $database) {}

    public function recentForPlatforms(array $platformIds, string $from, string $to, int $limit, bool $v2 = false): array
    {
        return $this->database->connection()->transaction(function () use ($platformIds, $from, $to, $limit, $v2): array {
            $query = $this->period($this->forPlatforms($platformIds, $v2), $from, $to);
            $this->assertResolvedCurrencies($query);
            $rows = $this->records($query, $v2)->orderByDesc('recorded_at')->orderByDesc('payment_id')->limit($limit + 1)->get();

            return ['data' => $rows->take($limit)->map(fn ($row) => $this->record($row, $v2))->all(), 'meta' => ['truncated' => $rows->count() > $limit]];
        });
    }

    public function byPaymentIdsForPlatforms(array $platformIds, array $paymentIds, bool $v2 = false): array
    {
        return $this->database->connection()->transaction(function () use ($platformIds, $paymentIds, $v2): array {
            $query = $this->forPlatforms($platformIds, $v2)->whereIn('payment_id', $paymentIds);
            $this->assertResolvedCurrencies($query);
            $rows = $this->records($query, $v2)->orderBy('payment_id')->get();
            $data = $rows->map(fn ($row) => $this->record($row, $v2))->all();

            return ['data' => $data, 'meta' => ['truncated' => false, 'missing_payment_ids' => array_values(array_diff($paymentIds, array_column($data, 'payment_id')))]];
        });
    }

    public function dailySummaryForPlatforms(array $platformIds, string $from, string $to, bool $v2 = false): array
    {
        return $this->database->connection()->transaction(function () use ($platformIds, $from, $to, $v2): array {
            $query = $this->period($this->forPlatforms($platformIds, $v2), $from, $to);
            $this->assertResolvedCurrencies($query);
            $query->select(['platform_id', 'currency'])
                ->selectRaw('DATE(recorded_at) AS recorded_on, COUNT(*) AS candidate_count')
                ->selectRaw('CAST(SUM(amount) AS CHAR) AS candidate_amount')
                ->selectRaw('SUM(CASE WHEN is_reportable_success = 1 THEN 1 ELSE 0 END) AS reportable_count')
                ->selectRaw('CAST(SUM(CASE WHEN is_reportable_success = 1 THEN amount ELSE 0 END) AS CHAR) AS reportable_amount')
                ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_count")
                ->selectRaw("CAST(SUM(CASE WHEN status = 'failed' THEN amount ELSE 0 END) AS CHAR) AS failed_amount")
                ->groupBy('platform_id', 'currency')->groupByRaw('DATE(recorded_at)')
                ->orderBy('platform_id')->orderBy('recorded_on')->orderBy('currency');
            if ($v2) {
                $query->addSelect('confirmed_by_crm_user_id')->groupBy('confirmed_by_crm_user_id')->orderBy('confirmed_by_crm_user_id');
            }
            $data = $query->get()->map(function ($row) use ($v2): array {
                $totals = [
                    'platform_id' => (int) $row->platform_id,
                    'recorded_on' => $row->recorded_on,
                    'currency' => $row->currency,
                    'candidate_count' => (int) $row->candidate_count,
                    'candidate_amount' => $this->decimal($row->candidate_amount),
                    'reportable_count' => (int) $row->reportable_count,
                    'reportable_amount' => $this->decimal($row->reportable_amount),
                    'failed_count' => (int) $row->failed_count,
                    'failed_amount' => $this->decimal($row->failed_amount),
                ];

                if ($v2) {
                    $totals['confirmed_by_crm_user_id'] = $row->confirmed_by_crm_user_id === null ? null : (int) $row->confirmed_by_crm_user_id;
                }

                return $totals;
            })->all();

            return ['data' => $data, 'meta' => ['complete' => true]];
        });
    }

    private function forPlatforms(array $platformIds, bool $v2): Builder
    {
        $connection = $this->database->connection();
        if (! $v2) {
            return $connection->table('ewms_kpi_payment_evidence')->whereIn('platform_id', $platformIds);
        }

        $evidence = $connection->table('ewms_kpi_payment_evidence as evidence')
            ->leftJoin(PaymentConfirmationEvidence::TABLE.' as confirmation', function ($join): void {
                $join->on('confirmation.payment_id', '=', 'evidence.payment_id')
                    ->on('confirmation.platform_id', '=', 'evidence.platform_id');
            })
            ->whereIn('evidence.platform_id', $platformIds)
            ->select('evidence.*', 'confirmation.crm_user_id as confirmed_by_crm_user_id');

        return $connection->query()->fromSub($evidence, 'attributed_evidence');
    }

    private function period(Builder $query, string $from, string $to): Builder
    {
        return $query->where('recorded_at', '>=', $from.' 00:00:00')
            ->where('recorded_at', '<', CarbonImmutable::parse($to, 'UTC')->addDay()->format('Y-m-d').' 00:00:00');
    }

    private function assertResolvedCurrencies(Builder $query): void
    {
        if ((clone $query)->where(fn (Builder $q) => $q->whereNull('currency')->orWhereRaw("TRIM(currency) = ''"))->exists()) {
            throw new RuntimeException('An evidence currency is unresolved.');
        }
    }

    private function records(Builder $query, bool $v2): Builder
    {
        $columns = $v2 ? ['payment_id', 'platform_id', 'recorded_at', 'currency', 'transaction_reference', 'status', 'is_reportable_success', 'confirmed_by_crm_user_id']
            : array_values(array_diff(self::COLUMNS, ['amount']));

        return $query->select($columns)->selectRaw('CAST(amount AS CHAR) AS amount');
    }

    private function record(object $row, bool $v2): array
    {
        if ($row->recorded_at === null) {
            throw new RuntimeException('An evidence timestamp is unresolved.');
        }

        $recordedAt = CarbonImmutable::parse($row->recorded_at, 'UTC');
        if ($v2) {
            return [
                'payment_id' => (int) $row->payment_id,
                'platform_id' => (int) $row->platform_id,
                'recorded_at' => $recordedAt->toIso8601ZuluString(),
                'recorded_on' => $recordedAt->toDateString(),
                'currency' => $row->currency,
                'candidate_amount' => $this->decimal($row->amount),
                'reportable_success' => (bool) $row->is_reportable_success,
                'payment_status' => $row->status,
                'reference' => $row->transaction_reference,
                'confirmed_by_crm_user_id' => $row->confirmed_by_crm_user_id === null ? null : (int) $row->confirmed_by_crm_user_id,
            ];
        }

        return [
            'payment_id' => (int) $row->payment_id,
            'crm_user_id' => $row->crm_user_id === null ? null : (int) $row->crm_user_id,
            'platform_id' => (int) $row->platform_id,
            'recorded_at' => $recordedAt->toIso8601ZuluString(),
            'amount' => $this->decimal($row->amount),
            'currency' => $row->currency,
            'transaction_reference' => $row->transaction_reference,
            'status' => $row->status,
            'reconciliation_state' => $row->reconciliation_state,
            'resolution_code' => $row->resolution_code,
            'is_reportable_success' => (int) $row->is_reportable_success,
        ];
    }

    private function decimal(string $value): string
    {
        if (! preg_match('/^(-?)([0-9]+)(?:\.([0-9]{1,2}))?$/D', $value, $parts)) {
            throw new RuntimeException('Invalid evidence decimal.');
        }
        $whole = ltrim($parts[2], '0') ?: '0';
        $fraction = str_pad($parts[3] ?? '', 2, '0');
        $sign = $parts[1] === '-' && ($whole !== '0' || $fraction !== '00') ? '-' : '';

        return $sign.$whole.'.'.$fraction;
    }
}
