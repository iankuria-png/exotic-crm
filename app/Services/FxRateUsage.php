<?php

namespace App\Services;

/** Which exchange rates produced a USD figure, one entry per currency and source. */
final class FxRateUsage
{
    /**
     * @param  iterable<array<string, mixed>|null>  $rows  conversion rows from ReportingCurrencyService
     * @return array<int, array<string, mixed>>
     */
    public static function summarise(iterable $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $amount = (float) ($row['source_amount'] ?? 0);
            if ($amount === 0.0) {
                continue;
            }
            $currency = $row['rate_source_currency'] ?? $row['source_currency'];
            $basis = $row['basis'] ?? 'missing';
            $group = &$groups[$currency.'|'.$basis.'|'.($row['source_name'] ?? '')];
            $group ??= ['currency' => $currency, 'basis' => $basis, 'source_name' => $row['source_name'] ?? null,
                'amount' => 0.0, 'converted' => 0.0, 'exact' => 0.0, 'from' => null, 'to' => null, 'carried' => 0];
            $group['amount'] += $amount;
            $group['converted'] += (float) ($row['normalized_amount'] ?? 0);
            $group['exact'] += $amount * (float) ($row['rate'] ?? 0);
            if (($date = $row['rate_date'] ?? null) !== null) {
                $group['from'] = min($group['from'] ?? $date, $date);
                $group['to'] = max($group['to'] ?? $date, $date);
                $group['carried'] = max($group['carried'], (int) round((strtotime($row['event_date'] ?? $date) - strtotime($date)) / 86400));
            }
            unset($group);
        }

        $usage = array_map(fn (array $group) => [
            'currency' => $group['currency'],
            'basis' => $group['basis'],
            'source_name' => $group['source_name'],
            'local_amount' => round($group['amount'], 2),
            'converted_amount' => $group['basis'] === 'missing' ? null : round($group['converted'], 2),
            // Averaged over the payments when the period spans several daily rates.
            'local_per_unit' => $group['exact'] > 0 ? round($group['amount'] / $group['exact'], 4) : null,
            'rate_date_from' => $group['from'],
            'rate_date_to' => $group['to'],
            'carried_forward_days' => $group['carried'],
        ], array_values($groups));
        usort($usage, fn (array $a, array $b) => [$b['converted_amount'] ?? PHP_INT_MAX, $a['currency']] <=> [$a['converted_amount'] ?? PHP_INT_MAX, $b['currency']]);

        return $usage;
    }
}
