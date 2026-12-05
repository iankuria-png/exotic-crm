<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reporting views treated a payment without a matching rate as if it were already in dollars, so
 * CFA and birr markets were overstated by hundreds of times. Local currency names now resolve to
 * their real currency, and a payment with no rate is counted instead of converted.
 */
return new class extends Migration
{
    private const VIEWS = ['vw_mcp_revenue_rollup', 'vw_agent_perf', 'vw_market_revenue', 'vw_payments_usd'];

    /** An official rate older than this gives way to a newer market rate. Matches the live FX setting. */
    private const OFFICIAL_DAYS = 5;

    public function up(): void
    {
        $this->dropViews();

        DB::statement("CREATE VIEW vw_payments_usd AS
            SELECT
                payment_id, platform_id, market_country, source_currency,
                amount AS amount_original,
                amount * usd_rate AS amount_usd,
                status, payment_date
            FROM ({$this->withRate($this->payments('payments.id AS payment_id, platforms.country AS market_country, payments.status AS status'))}) converted");

        $this->createTotalsView('vw_mcp_revenue_rollup', 'platform_id', 'entries');
        $this->createTotalsView('vw_market_revenue', 'platform_id, market_name, market_country', 'payments_count',
            'platforms.name AS market_name, platforms.country AS market_country');
        $this->createTotalsView('vw_agent_perf', 'agent_id, agent_role, platform_id', 'payments_count',
            'deals.assigned_to AS agent_id, users.role AS agent_role',
            'INNER JOIN deals ON deals.id = payments.deal_id AND deals.assigned_to IS NOT NULL INNER JOIN users ON users.id = deals.assigned_to');
    }

    /** Adds up each day's local currency first, so a rate is looked up once per day instead of once per payment. */
    private function createTotalsView(string $view, string $keys, string $countColumn, string $columns = '', string $joins = ''): void
    {
        $daily = "SELECT {$keys}, payment_date, source_currency, SUM(amount) AS amount, COUNT(*) AS payments
            FROM ({$this->payments($columns, $joins)}) reportable
            GROUP BY {$keys}, payment_date, source_currency";

        DB::statement("CREATE VIEW {$view} AS
            SELECT {$keys}, payment_date AS revenue_date,
                SUM(amount * usd_rate) AS revenue_usd,
                SUM(payments) AS {$countColumn},
                SUM(CASE WHEN usd_rate IS NULL THEN payments ELSE 0 END) AS payments_without_rate
            FROM ({$this->withRate($daily)}) converted
            GROUP BY {$keys}, payment_date");
    }

    private function payments(string $columns = '', string $joins = ''): string
    {
        $columns = $columns === '' ? '' : ", {$columns}";

        return "SELECT payments.platform_id AS platform_id, payments.amount AS amount,
                {$this->currencyExpression()} AS source_currency,
                {$this->date('COALESCE(payments.completed_at, payments.created_at)')} AS payment_date{$columns}
            FROM payments
            LEFT JOIN platforms ON platforms.id = payments.platform_id {$joins}
            WHERE {$this->reportableWhere()}";
    }

    /** The rate order matches ReportingCurrencyService: that day's manual rate, the central bank, then the market. */
    private function withRate(string $source): string
    {
        $rateDate = $this->sqlite() ? 'date(fx.rate_date)' : 'fx.rate_date';
        $oldestOfficial = $this->sqlite()
            ? "date(source.payment_date, '-".self::OFFICIAL_DAYS." day')"
            : 'DATE_SUB(source.payment_date, INTERVAL '.self::OFFICIAL_DAYS.' DAY)';
        $rate = fn (string $conditions) => "(SELECT fx.rate FROM reporting_fx_rates fx
                WHERE fx.source_currency = source.source_currency AND fx.target_currency = 'USD'
                  AND {$rateDate} <= source.payment_date AND {$conditions}
                ORDER BY fx.rate_date DESC LIMIT 1)";

        return "SELECT source.*, CASE WHEN source.source_currency = 'USD' THEN 1 ELSE COALESCE(
                {$rate("fx.provider = 'manual' AND {$rateDate} = source.payment_date")},
                {$rate("fx.provider = 'official' AND {$rateDate} >= {$oldestOfficial}")},
                {$rate("fx.provider <> 'manual'")}
            ) END AS usd_rate FROM ({$source}) source";
    }

    public function down(): void
    {
        $this->dropViews();
        (require __DIR__.'/2026_10_03_150010_exclude_send_love_from_ai_reporting_views.php')->up();
        (require __DIR__.'/2026_10_03_150020_exclude_send_love_from_mcp_reporting_views.php')->up();
    }

    private function dropViews(): void
    {
        foreach (self::VIEWS as $view) {
            DB::statement("DROP VIEW IF EXISTS {$view}");
        }
    }

    private function sqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }

    private function date(string $expression): string
    {
        return $this->sqlite() ? "date({$expression})" : "DATE({$expression})";
    }

    private function currencyExpression(): string
    {
        $raw = "UPPER(REPLACE(REPLACE(REPLACE(TRIM(COALESCE(payments.currency, platforms.currency_code, 'USD')), ' ', ''), ',', ''), '.', ''))";
        // Gambia also takes West African CFA beside its own dalasi.
        $xof = $this->marketMatches(['Benin', 'Benin Republic', 'Burkina Faso', "Cote d'Ivoire", "Côte d'Ivoire", 'Guinea-Bissau', 'Guinea Bissau', 'Ivory Coast', 'Mali', 'Niger', 'Senegal', 'Togo', 'BEN', 'BFA', 'CIV', 'GNB', 'MLI', 'NER', 'SEN', 'TGO', 'Gambia', 'The Gambia', 'GM', 'GMB']);
        $xaf = $this->marketMatches(['Cameroon', 'Central African Republic', 'Chad', 'Congo', 'Equatorial Guinea', 'Gabon', 'Republic of the Congo', 'CMR', 'CAF', 'TCD', 'COG', 'GNQ', 'GAB']);

        return "CASE
            WHEN {$raw} IN ('KSH', 'KSHS') THEN 'KES'
            WHEN {$raw} IN ('TSH', 'TSHS') THEN 'TZS'
            WHEN {$raw} = 'NAIRA' THEN 'NGN'
            WHEN {$raw} = 'CEDI' THEN 'GHS'
            WHEN {$raw} IN ('BIR', 'BIRR') THEN 'ETB'
            WHEN {$raw} IN ('USD$', '$') THEN 'USD'
            WHEN {$raw} IN ('CFA', 'FCFA') AND {$xof} THEN 'XOF'
            WHEN {$raw} IN ('CFA', 'FCFA') AND {$xaf} THEN 'XAF'
            ELSE {$raw}
        END";
    }

    private function marketMatches(array $values): string
    {
        $quoted = collect($values)->map(fn (string $value) => "'".str_replace("'", "''", $value)."'")->implode(', ');

        return "(COALESCE(platforms.country, '') IN ({$quoted}) OR COALESCE(platforms.name, '') IN ({$quoted}))";
    }

    private function reportableWhere(): string
    {
        $clauses = ["payments.status IN ('completed', 'expired')"];
        foreach ([
            'purpose' => "(payments.purpose IS NULL OR payments.purpose NOT IN ('wallet_topup', 'visitor_contact_unlock', 'premium_content_sale', 'monetize_pass', 'send_love'))",
            'record_classification' => "(payments.record_classification IS NULL OR payments.record_classification <> 'test')",
            'provider_environment' => "(payments.provider_environment IS NULL OR LOWER(payments.provider_environment) <> 'sandbox')",
            'reconciliation_state' => "(payments.reconciliation_state IS NULL OR payments.reconciliation_state <> 'manual_review')",
            'resolution_code' => "(payments.resolution_code IS NULL OR payments.resolution_code NOT IN ('reversed', 'invalid_reference'))",
        ] as $column => $clause) {
            if (Schema::hasColumn('payments', $column)) {
                $clauses[] = $clause;
            }
        }

        return implode(' AND ', $clauses);
    }
};
