import React, { useEffect, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import api from '../services/api';
import SectionFrame from '../components/SectionFrame';
import CountryRevenueWidget from '../components/dashboard/CountryRevenueWidget';
import QuickStatsWidget from '../components/dashboard/QuickStatsWidget';
import RecentActivityWidget from '../components/dashboard/RecentActivityWidget';
import CommsBalanceWidget from '../components/dashboard/CommsBalanceWidget';
import ProfileEngagementWidget from '../components/dashboard/ProfileEngagementWidget';
import ProfileMovementWidget from '../components/dashboard/ProfileMovementWidget';
import RevenueByPackageWidget from '../components/dashboard/RevenueByPackageWidget';
import SalesDashboardView from '../components/dashboard/SalesDashboardView';
import WeeklyPrioritiesPanel from '../components/dashboard/WeeklyPrioritiesPanel';
import CeoDashboard from './CeoDashboard';
import AiInsightsPanel from '../components/ai/AiInsightsPanel';
import useDashboardWidgets from '../hooks/useDashboardWidgets';
import useReportingCurrency from '../hooks/useReportingCurrency';
import { useAuth } from '../hooks/useAuth';
import { getCountryFlag } from '../utils/flags';
import { formatCurrency, asNumber } from '../utils/currency';
import CurrencyAmount from '../components/CurrencyAmount';
import ReportingCurrencyControl from '../components/ReportingCurrencyControl';
import MetricCard from '../components/MetricCard';
import FxNormalizationNotice from '../components/FxNormalizationNotice';

const DASHBOARD_REFRESH_MS = 30_000;
const LIST_PREVIEW_LIMIT = 6;
const DASHBOARD_MARKET_STORAGE_KEY = 'exoticcrm.dashboard.market_filter';
const CEO_VIEW_MODE_STORAGE_KEY = 'exoticcrm.dashboard.ceo_view_mode';

function clampPercent(value) {
    return Math.max(0, Math.min(100, value));
}

function normalizePlatformFilter(value) {
    const raw = String(value ?? '').trim();
    if (raw === '') {
        return '';
    }

    return /^\d+$/.test(raw) ? raw : '';
}

function formatDate(value) {
    if (!value) return '--';
    const normalized = /^\d{4}-\d{2}-\d{2}$/.test(String(value))
        ? `${value}T00:00:00`
        : value;
    const date = new Date(normalized);
    if (Number.isNaN(date.getTime())) return '--';
    return date.toLocaleDateString();
}

function apiErrorMessage(error, fallback) {
    return error?.response?.data?.message || fallback;
}

function toInputDateString(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function buildRelativeDaysWindow(days) {
    const end = new Date();
    const start = new Date();
    start.setDate(end.getDate() - (days - 1));

    return {
        from: toInputDateString(start),
        to: toInputDateString(end),
    };
}

function resolveCountryRangeMode(fromDate, toDate) {
    const weekWindow = buildRelativeDaysWindow(7);
    if (fromDate === weekWindow.from && toDate === weekWindow.to) {
        return 'week';
    }

    const monthWindow = buildRelativeDaysWindow(30);
    if (fromDate === monthWindow.from && toDate === monthWindow.to) {
        return 'month';
    }

    return 'custom';
}

function formatRelativeTime(value) {
    if (!value) return '--';
    const timestamp = new Date(value).getTime();
    if (Number.isNaN(timestamp)) return '--';

    const deltaMinutes = Math.floor((Date.now() - timestamp) / 60_000);
    if (deltaMinutes < 1) return 'just now';
    if (deltaMinutes < 60) return `${deltaMinutes}m ago`;

    const deltaHours = Math.floor(deltaMinutes / 60);
    if (deltaHours < 24) return `${deltaHours}h ago`;

    const deltaDays = Math.floor(deltaHours / 24);
    return `${deltaDays}d ago`;
}

function formatExpiryWindow(value) {
    if (!value) return 'No expiry date';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return 'No expiry date';

    const daysDiff = Math.ceil((date.getTime() - Date.now()) / 86_400_000);
    if (daysDiff < 0) return `${Math.abs(daysDiff)}d overdue`;
    if (daysDiff === 0) return 'Due today';
    return `${daysDiff}d left`;
}

function formatDelta(value) {
    const numeric = Number(value);
    if (!Number.isFinite(numeric)) return null;
    if (numeric === 0) return 'Flat vs previous window';
    return `${numeric > 0 ? '+' : ''}${numeric}% vs previous window`;
}

function describeDashboardError(error) {
    const status = error?.response?.status;
    if (status === 500) {
        return 'The server returned a 500 error for this dashboard scope. Metrics are hidden until a successful refresh.';
    }

    if (typeof error?.message === 'string' && error.message.trim() !== '') {
        return error.message.trim();
    }

    return 'We could not load the latest dashboard metrics for this view.';
}

function LoadingRows() {
    return (
        <div className="space-y-2">
            {[1, 2, 3].map((item) => (
                <div key={item} className="h-14 animate-pulse rounded-md bg-slate-100" />
            ))}
        </div>
    );
}

function EmptyState({ message }) {
    return (
        <div className="rounded-md border border-dashed border-slate-200 bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
            {message}
        </div>
    );
}

function DashboardErrorBanner({ message, onRetry }) {
    return (
        <div className="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p className="font-semibold">Dashboard data is temporarily unavailable.</p>
                    <p className="mt-1 text-rose-700">{message}</p>
                </div>
                <button
                    type="button"
                    onClick={onRetry}
                    className="rounded-md border border-rose-300 bg-white px-3 py-1.5 text-sm font-semibold text-rose-700 transition hover:bg-rose-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"
                >
                    Retry
                </button>
            </div>
        </div>
    );
}

function InfoHint({ text }) {
    return (
        <span
            className="inline-flex h-4 w-4 items-center justify-center rounded-full border border-slate-300 bg-white text-[10px] font-semibold text-slate-500 cursor-help"
            title={text}
            aria-label={text}
        >
            ?
        </span>
    );
}

function MetricProgress({ label, helper, value, tone, tooltip }) {
    const clamped = clampPercent(value);
    const fillMap = {
        accent: 'bg-teal-600',
        success: 'bg-emerald-600',
        warning: 'bg-amber-600',
    };

    return (
        <div className="space-y-1.5">
            <div className="flex items-center justify-between">
                <p className="flex items-center gap-1.5 text-sm font-medium text-slate-700">
                    {label}
                    {tooltip ? (
                        <span
                            className="inline-flex h-4 w-4 items-center justify-center rounded-full border border-slate-200 text-[10px] font-semibold text-slate-400 cursor-help"
                            title={tooltip}
                        >
                            ?
                        </span>
                    ) : null}
                </p>
                <p className="crm-mono text-xs font-semibold text-slate-500">{Math.round(clamped)}%</p>
            </div>
            <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                <div className={`h-full rounded-full ${fillMap[tone] || fillMap.accent}`} style={{ width: `${clamped}%` }} />
            </div>
            <p className="text-xs text-slate-500">{helper}</p>
        </div>
    );
}

function PreviewFooter({ hiddenCount, noun, ctaLabel, onOpen }) {
    if (hiddenCount <= 0) return null;

    return (
        <div className="flex items-center justify-between gap-3">
            <p className="text-sm text-slate-500">+{hiddenCount} more {noun}</p>
            <button
                type="button"
                onClick={onOpen}
                className="text-sm font-semibold text-teal-700 transition hover:text-teal-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
            >
                {ctaLabel}
            </button>
        </div>
    );
}


function RetentionWatchWidget({ summary, isLoading, onOpenWatchlist }) {
    const watchCount = asNumber(summary?.watch_count);
    const logoChurn30d = Number(summary?.logo_churn_30d || 0);
    const bandDistribution = summary?.band_distribution || {};
    const behaviorDistribution = summary?.behavior_distribution || {};
    const bandOrder = ['Critical', 'Needs Attention', 'Watchlist', 'Stable'];
    const monochromeBadgeClasses = {
        Stable: 'border-slate-200 bg-white text-slate-500',
        Watchlist: 'border-slate-300 bg-white text-slate-700',
        'Needs Attention': 'border-slate-500 bg-slate-50 text-slate-800',
        Critical: 'border-slate-900 bg-slate-100 text-slate-950',
    };
    const bandEntries = bandOrder.map((band) => ({
        band,
        count: asNumber(bandDistribution?.[band]),
    }));
    const totalBandCount = bandEntries.reduce((sum, entry) => sum + entry.count, 0);
    const behaviorEntries = Object.entries(behaviorDistribution)
        .map(([behavior, count]) => ({ behavior, count: asNumber(count) }))
        .sort((left, right) => right.count - left.count)
        .slice(0, 4);
    const totalBehaviorCount = behaviorEntries.reduce((sum, entry) => sum + entry.count, 0);

    const shareOf = (count, total) => {
        if (!total) {
            return 0;
        }

        return Math.round((count / total) * 100);
    };

    return (
        <SectionFrame
            title="Retention Watch"
            subtitle="Churn signals"
            action={(
                <button
                    type="button"
                    onClick={onOpenWatchlist}
                    className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                >
                    Open clients
                </button>
            )}
        >
            {isLoading ? (
                <LoadingRows />
            ) : (
                <div className="space-y-5">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Watch count</p>
                                <InfoHint text="Clients currently flagged for retention follow-up in the active dashboard scope." />
                            </div>
                            <p className="mt-2 text-3xl leading-none font-semibold text-slate-950">{watchCount.toLocaleString()}</p>
                        </div>
                        <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Logo churn 30d</p>
                                <InfoHint text="Trailing 30-day churn from daily snapshots. Not computed live on page load." />
                            </div>
                            <p className="mt-2 text-3xl leading-none font-semibold text-slate-950">{logoChurn30d.toFixed(2)}%</p>
                        </div>
                    </div>

                    <div className="space-y-4">
                        <div>
                            <div className="mb-2 flex items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <p className="text-sm font-semibold text-slate-900">Band mix</p>
                                    <InfoHint text="Distribution of retention risk across the current dashboard scope." />
                                </div>
                            </div>
                            <div className="space-y-2">
                                {bandEntries.map(({ band, count }) => {
                                    const share = shareOf(count, totalBandCount);

                                    return (
                                        <div key={band} className="space-y-1.5">
                                            <div className="flex items-center justify-between gap-3">
                                                <div className="flex min-w-0 items-center gap-2">
                                                    <span className={`inline-flex shrink-0 items-center rounded-full border px-2.5 py-1 text-[11px] font-semibold whitespace-nowrap ${monochromeBadgeClasses[band] || monochromeBadgeClasses.Watchlist}`}>
                                                        {band}
                                                    </span>
                                                </div>
                                                <div className="shrink-0 text-right">
                                                    <p className="text-base font-semibold text-slate-950">{count.toLocaleString()}</p>
                                                    <p className="text-[11px] font-medium text-slate-500">{share}%</p>
                                                </div>
                                            </div>
                                            <div className="h-1.5 overflow-hidden rounded-full bg-slate-100">
                                                <div
                                                    className="h-full rounded-full bg-slate-700"
                                                    style={{ width: `${Math.max(share, count > 0 ? 4 : 0)}%` }}
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        <div>
                            <div className="mb-2 flex items-center gap-2">
                                <p className="text-sm font-semibold text-slate-900">Behavior mix</p>
                                <InfoHint text="Behavior tags explain the dominant reasons clients are drifting." />
                            </div>
                            {behaviorEntries.length ? (
                                <div className="space-y-2">
                                    {behaviorEntries.map(({ behavior, count }) => {
                                        const share = shareOf(count, totalBehaviorCount);

                                        return (
                                            <div key={behavior} className="space-y-1.5">
                                                <div className="flex items-center justify-between gap-3">
                                                    <p className="min-w-0 truncate text-sm font-medium text-slate-700">{behavior}</p>
                                                    <div className="shrink-0 text-right">
                                                        <p className="text-base font-semibold text-slate-950">{count.toLocaleString()}</p>
                                                        <p className="text-[11px] font-medium text-slate-500">{share}%</p>
                                                    </div>
                                                </div>
                                                <div className="h-1.5 overflow-hidden rounded-full bg-slate-100">
                                                    <div
                                                        className="h-full rounded-full bg-slate-700"
                                                        style={{ width: `${Math.max(share, count > 0 ? 4 : 0)}%` }}
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            ) : (
                                <EmptyState message="Behavior data will appear once retention snapshots have enough history." />
                            )}
                        </div>
                    </div>
                </div>
            )}
        </SectionFrame>
    );
}

function OperationsDashboard({ user }) {
    const navigate = useNavigate();
    const { config: widgetConfig } = useDashboardWidgets();
    const [platformFilter, setPlatformFilter] = useState(() => {
        if (typeof window === 'undefined') {
            return '';
        }

        return normalizePlatformFilter(window.localStorage.getItem(DASHBOARD_MARKET_STORAGE_KEY));
    });
    const fromDateInputRef = useRef(null);
    const [fromDate, setFromDate] = useState(() => buildRelativeDaysWindow(30).from);
    const [toDate, setToDate] = useState(() => buildRelativeDaysWindow(30).to);
    const [movementBucket, setMovementBucket] = useState('day');
    const reportingCurrency = useReportingCurrency({ preferFlat: !platformFilter });

    const { data, error, isError, isLoading, refetch } = useQuery({
        queryKey: ['dashboard', platformFilter, fromDate, toDate, reportingCurrency.displayMode, reportingCurrency.targetCurrency],
        queryFn: () =>
            api.get('/crm/dashboard', {
                params: {
                    ...(platformFilter ? { platform_id: Number(platformFilter) } : {}),
                    ...(fromDate ? { from: fromDate } : {}),
                    ...(toDate ? { to: toDate } : {}),
                    ...reportingCurrency.queryParams,
                },
            }).then((response) => response.data),
        retry: false,
        refetchInterval: (query) => (query.state.status === 'error' ? false : DASHBOARD_REFRESH_MS),
    });

    const countryRevenueQuery = useQuery({
        queryKey: ['dashboard-country-revenue', platformFilter, fromDate, toDate, reportingCurrency.displayMode, reportingCurrency.targetCurrency],
        queryFn: () =>
            api.get('/crm/dashboard/country-revenue', {
                params: {
                    ...(platformFilter ? { platform_id: Number(platformFilter) } : {}),
                    from: fromDate,
                    to: toDate,
                    ...reportingCurrency.queryParams,
                },
            }).then((response) => response.data),
        retry: false,
        refetchInterval: (query) => (query.state.status === 'error' ? false : DASHBOARD_REFRESH_MS),
    });

    const profileMovementQuery = useQuery({
        queryKey: ['dashboard-profile-movement', platformFilter, fromDate, toDate, movementBucket],
        queryFn: () =>
            api.get('/crm/dashboard/profile-movement', {
                params: {
                    ...(platformFilter ? { platform_id: Number(platformFilter) } : {}),
                    from: fromDate,
                    to: toDate,
                    bucket: movementBucket,
                },
            }).then((response) => response.data),
        retry: false,
        refetchInterval: (query) => (query.state.status === 'error' ? false : DASHBOARD_REFRESH_MS),
    });

    const { data: integrationData } = useQuery({
        queryKey: ['settings-integrations', 'dashboard-filter'],
        queryFn: () => api.get('/crm/settings/integrations').then((response) => response.data),
    });

    const platforms = integrationData?.platforms || [];
    const selectedPlatform = platforms.find(
        (platform) => String(platform.platform_id) === String(platformFilter),
    ) || null;
    const selectedCurrency = selectedPlatform?.currency || 'KES';
    const withMarketScope = (path) => {
        if (!platformFilter) {
            return path;
        }

        const [pathname, search = ''] = path.split('?');
        const params = new URLSearchParams(search);
        params.set('platform_id', platformFilter);
        const query = params.toString();

        return query ? `${pathname}?${query}` : pathname;
    };
    const allTimeWindowFrom = data?.window?.all_time_from || data?.window?.default_from || data?.filters?.from || '';
    const allTimeWindowTo = data?.window?.all_time_to || data?.window?.default_to || data?.filters?.to || '';

    useEffect(() => {
        if (typeof window === 'undefined') {
            return;
        }

        if (platformFilter) {
            window.localStorage.setItem(DASHBOARD_MARKET_STORAGE_KEY, platformFilter);
            return;
        }

        window.localStorage.removeItem(DASHBOARD_MARKET_STORAGE_KEY);
    }, [platformFilter]);

    useEffect(() => {
        if (!platformFilter || !platforms.length) {
            return;
        }

        const stillAccessible = platforms.some(
            (platform) => String(platform.platform_id) === String(platformFilter),
        );

        if (!stillAccessible) {
            setPlatformFilter('');
        }
    }, [platformFilter, platforms]);

    const hasDashboardError = isError;
    const dashboardErrorMessage = describeDashboardError(error);
    const dashboardDependencyErrorMessage = 'This widget depends on the main dashboard summary, which is currently unavailable.';
    const countryRevenueErrorMessage = countryRevenueQuery.isError
        ? 'Top-performing countries could not be loaded for this scope right now.'
        : null;
    const kpis = data?.kpis || {};
    const activeClients = hasDashboardError ? null : asNumber(kpis.active_clients);
    const totalClients = hasDashboardError ? null : asNumber(kpis.total_clients);
    const pendingLeads = hasDashboardError ? null : asNumber(kpis.pending_leads);
    const totalLeads = hasDashboardError ? null : asNumber(kpis.total_leads);
    const revenueWindow = hasDashboardError ? null : (kpis.revenue_window ?? kpis.revenue_mtd ?? null);
    const revenueWindowBreakdown = hasDashboardError ? {} : (kpis.revenue_window_breakdown ?? kpis.revenue_mtd_breakdown ?? {});
    const revenueWindowNormalized = hasDashboardError ? null : (kpis.revenue_window_normalized ?? kpis.revenue_mtd_normalized ?? null);
    const revenueWindowNormalizationMeta = hasDashboardError ? null : (kpis.revenue_window_normalization_meta ?? kpis.revenue_mtd_normalization_meta ?? null);
    const revenueWindowNormalizedDisplay = kpis.revenue_window_normalized_display
        || (revenueWindowNormalized !== null ? formatCurrency(revenueWindowNormalized, kpis.normalized_currency || reportingCurrency.targetCurrency) : null);
    const isMixedRevenue = kpis.revenue_is_mixed ?? Object.keys(revenueWindowBreakdown).length > 1;
    const averageTicketWindow = hasDashboardError ? null : (kpis.average_ticket_window ?? null);
    const resolvedRevenueCurrency = Object.keys(revenueWindowBreakdown).length === 1
        ? Object.keys(revenueWindowBreakdown)[0]
        : selectedCurrency;
    const isAllMarketsScope = !platformFilter;
    const revenueDeltaLabel = hasDashboardError || kpis.revenue_delta_percent == null ? null : formatDelta(kpis.revenue_delta_percent);
    const recentPaymentsCount = hasDashboardError ? null : asNumber(kpis.completed_payments_window ?? kpis.completed_payments_mtd ?? kpis.recent_payments);
    const unmatchedPaymentsWindow = hasDashboardError ? null : asNumber(kpis.unmatched_payments_window ?? kpis.unmatched_payments);
    const paymentRecoveryPending = hasDashboardError ? null : asNumber(kpis.payment_recovery_pending);
    const paymentRecoveryFailed = hasDashboardError ? null : asNumber(kpis.payment_recovery_failed);
    const paymentRecoveryUnmatched = hasDashboardError ? null : asNumber(kpis.payment_recovery_unmatched);
    const paymentRecoveryQueueTotal = hasDashboardError ? null : asNumber(kpis.payment_recovery_queue_total);
    const failedPaymentRecovery = hasDashboardError ? {} : (kpis.failed_payment_recovery || {});
    const failedPaymentRecoveryRate = Number(failedPaymentRecovery.payment_recovery_rate || 0);
    const failedPaymentRecoveryCustomersRate = Number(failedPaymentRecovery.customer_recovery_rate || 0);
    const failedPaymentsWindow = asNumber(failedPaymentRecovery.failed_payments);
    const recoveredPaymentsWindow = asNumber(failedPaymentRecovery.recovered_payments);
    const renewalRisk72h = hasDashboardError ? null : asNumber(kpis.renewal_risk_72h ?? kpis.expiring_soon);
    const renewalPipeline14d = hasDashboardError ? null : asNumber(kpis.renewal_pipeline_4_14d);
    const renewalWorkload14d = hasDashboardError ? null : asNumber(kpis.renewal_workload_14d ?? ((renewalRisk72h ?? 0) + (renewalPipeline14d ?? 0)));
    const retentionSummary = hasDashboardError ? {} : (data?.retention_summary || {});
    const retentionWatchCount = hasDashboardError ? null : asNumber(retentionSummary.watch_count);
    const logoChurn30d = hasDashboardError ? null : Number(retentionSummary.logo_churn_30d || 0);

    const matchQuality = !hasDashboardError && recentPaymentsCount > 0
        ? clampPercent(((recentPaymentsCount - unmatchedPaymentsWindow) / recentPaymentsCount) * 100)
        : 100;
    const leadBacklog = !hasDashboardError && totalLeads > 0 ? clampPercent((pendingLeads / totalLeads) * 100) : 0;
    const activeCoverage = !hasDashboardError && totalClients > 0 ? clampPercent((activeClients / totalClients) * 100) : 0;

    const todayLabel = new Intl.DateTimeFormat('en-KE', {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
    }).format(new Date());

    const revenueValue = reportingCurrency.isFlat && revenueWindowNormalized !== null
        ? (
            isAllMarketsScope ? revenueWindowNormalizedDisplay : (
                <div>
                    <p className="text-2xl leading-tight font-semibold tracking-tight text-slate-900">{revenueWindowNormalizedDisplay}</p>
                    <CurrencyAmount breakdown={revenueWindowBreakdown} scalarAmount={revenueWindow} fallbackCurrency={selectedCurrency} className="mt-1 text-xs font-medium text-slate-500" stackClassName="text-xs leading-snug font-medium text-slate-500" />
                    <FxNormalizationNotice meta={revenueWindowNormalizationMeta} className="mt-2" />
                </div>
            )
        )
        : reportingCurrency.isFlat
            ? (
                isAllMarketsScope ? 'Mixed scope' : (
                    <div>
                        <CurrencyAmount breakdown={revenueWindowBreakdown} scalarAmount={revenueWindow} fallbackCurrency={selectedCurrency} stackClassName="text-2xl leading-tight font-semibold tracking-tight text-slate-900" />
                        <FxNormalizationNotice meta={revenueWindowNormalizationMeta} className="mt-2" />
                    </div>
                )
            )
            : (
                isAllMarketsScope && isMixedRevenue
                    ? 'Mixed currencies'
                    : <CurrencyAmount breakdown={revenueWindowBreakdown} scalarAmount={revenueWindow} fallbackCurrency={selectedCurrency} stackClassName="text-2xl leading-tight font-semibold tracking-tight text-slate-900" />
            );

    // Collected revenue matches the CEO dashboard: paid (new-cash) payments across all products.
    const collectedPaymentsCount = hasDashboardError ? null : asNumber(kpis.collected_payments_window ?? recentPaymentsCount);
    const revenueHint = collectedPaymentsCount > 0
        ? isAllMarketsScope
            ? `${collectedPaymentsCount} cash payments across accessible markets · all products`
            : isMixedRevenue
                ? `${collectedPaymentsCount} cash payments • ${reportingCurrency.isFlat ? `normalized to ${kpis.normalized_currency || reportingCurrency.targetCurrency}` : 'mixed currencies'}`
                : `${collectedPaymentsCount} cash payments • avg ${formatCurrency(averageTicketWindow, resolvedRevenueCurrency)} · all products`
        : 'No cash payments in selected range';

    const revenueSubHint = isAllMarketsScope
        ? reportingCurrency.isFlat
            ? 'Market-level revenue detail is shown in Top Performing Countries below.'
            : 'Switch to Flat for one pan-African total, or use Top Performing Countries below.'
        : revenueDeltaLabel || 'No comparable baseline yet';

    const metrics = hasDashboardError ? [
        {
            key: 'revenue',
            label: 'Collected Revenue',
            value: 'Unavailable',
            hint: 'The dashboard summary request failed before revenue KPIs could load.',
            subHint: 'Use Retry above after the backend issue is resolved.',
            tone: 'danger',
        },
        {
            key: 'clients',
            label: 'Active Profiles',
            value: 'Unavailable',
            hint: 'Coverage metrics are hidden until the dashboard summary succeeds.',
            tone: 'danger',
        },
        {
            key: 'recovery',
            label: 'Payment Recovery Queue',
            value: 'Unavailable',
            hint: 'Recovery queue metrics could not be loaded.',
            subHint: 'Failed-payment recovery rate is hidden until the summary endpoint recovers.',
            tone: 'danger',
        },
        {
            key: 'renewals',
            label: 'Renewal Workload (14d)',
            value: 'Unavailable',
            hint: 'Renewal workload is unavailable for this failed dashboard refresh.',
            tone: 'danger',
        },
        {
            key: 'retention_watch',
            label: 'Retention Watch',
            value: 'Unavailable',
            hint: 'Retention signals are hidden until the summary endpoint recovers.',
            subHint: 'Separately-fetched widgets below may still load.',
            tone: 'danger',
        },
    ] : [
        {
            key: 'revenue',
            label: 'Collected Revenue',
            value: revenueValue,
            hint: revenueHint,
            subHint: revenueSubHint,
            tone: 'accent',
            onClick: () => navigate(withMarketScope('/payments?status=completed')),
        },
        {
            key: 'clients',
            label: 'Active Profiles',
            value: activeClients.toLocaleString(),
            hint: `${Math.round(activeCoverage)}% coverage of ${totalClients.toLocaleString()} records`,
            tone: 'default',
            onClick: () => navigate(withMarketScope('/clients?status=publish')),
        },
        {
            key: 'recovery',
            label: 'Payment Recovery Queue',
            value: paymentRecoveryQueueTotal.toLocaleString(),
            hint: paymentRecoveryQueueTotal > 0
                ? `${paymentRecoveryFailed} failed • ${paymentRecoveryPending} pending • ${paymentRecoveryUnmatched} unmatched`
                : 'No payment recovery backlog',
            subHint: failedPaymentsWindow > 0
                ? `${failedPaymentRecoveryRate.toFixed(1)}% recovered · ${recoveredPaymentsWindow}/${failedPaymentsWindow} failed payments · ${failedPaymentRecoveryCustomersRate.toFixed(1)}% of customers`
                : 'No failed payments in selected range',
            tone: paymentRecoveryQueueTotal > 0 ? 'danger' : 'default',
            onClick: () => navigate(withMarketScope('/payments?status=recovery_queue')),
        },
        {
            key: 'renewals',
            label: 'Renewal Workload (14d)',
            value: renewalWorkload14d.toLocaleString(),
            hint: renewalWorkload14d > 0
                ? `${renewalRisk72h} in 0-3d • ${renewalPipeline14d} in 4-14d`
                : 'No renewals due in next 14 days',
            tone: renewalWorkload14d > 0 ? 'warning' : 'default',
            onClick: () => navigate(withMarketScope('/deals?bucket=workload')),
        },
        {
            key: 'retention_watch',
            label: 'Retention Watch',
            value: retentionWatchCount.toLocaleString(),
            hint: retentionWatchCount > 0
                ? `${logoChurn30d.toFixed(2)}% logo churn in trailing 30 days`
                : 'No clients flagged',
            subHint: 'Signals combine payments, renewals, engagement, reminders, and market baseline.',
            tone: retentionWatchCount > 0 ? 'danger' : 'default',
            onClick: () => navigate(withMarketScope('/clients?retention_band=watch')),
        },
    ];

    const expiringDeals = hasDashboardError ? [] : (data?.expiring_deals || []);
    const expiringPreview = expiringDeals.slice(0, LIST_PREVIEW_LIMIT);
    const hiddenExpiringCount = Math.max(0, expiringDeals.length - LIST_PREVIEW_LIMIT);

    const followUps = hasDashboardError ? [] : (data?.upcoming_follow_ups || []);
    const followUpPreview = followUps.slice(0, LIST_PREVIEW_LIMIT);
    const hiddenFollowUpCount = Math.max(0, followUps.length - LIST_PREVIEW_LIMIT);
    const appliedRangeFrom = data?.window?.applied_from || data?.filters?.from || fromDate || '';
    const appliedRangeTo = data?.window?.applied_to || data?.filters?.to || toDate || '';
    const last30DayWindow = buildRelativeDaysWindow(30);
    const isThirtyDayRange = fromDate === last30DayWindow.from && toDate === last30DayWindow.to;
    const countryRangeMode = resolveCountryRangeMode(fromDate, toDate);
    const isAllTimeRange = Boolean(
        allTimeWindowFrom
        && allTimeWindowTo
        && fromDate === allTimeWindowFrom
        && toDate === allTimeWindowTo
    );
    const countryRevenue = Array.isArray(countryRevenueQuery.data) ? countryRevenueQuery.data : [];

    const applyAllTimeWindow = () => {
        if (!allTimeWindowFrom || !allTimeWindowTo) {
            return;
        }

        setFromDate(allTimeWindowFrom);
        setToDate(allTimeWindowTo);
    };

    const applyRelativeDaysWindow = (days) => {
        const nextWindow = buildRelativeDaysWindow(days);
        setFromDate(nextWindow.from);
        setToDate(nextWindow.to);
    };

    const resetFilters = () => {
        setPlatformFilter('');
        applyRelativeDaysWindow(30);
    };

    return (
        <div className="space-y-4" data-tour="dashboard-overview">
            <section className="rounded-lg border border-slate-200 bg-white px-5 py-5 shadow-sm">
                <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{todayLabel}</p>
                        <h2 className="mt-1 text-[2.1rem] leading-[1.08] font-semibold tracking-tight text-slate-900 sm:text-[2.3rem]">Dashboard</h2>
                        <p className="mt-1.5 text-[1.05rem] text-slate-600">Sales, payments, and renewal workload in one operational view.</p>
                    </div>

                    <div className="flex flex-wrap gap-2 xl:justify-end">
                        <ReportingCurrencyControl reporting={reportingCurrency} />
                    </div>
                </div>

                <div className="mt-4 rounded-xl border border-slate-200 bg-slate-50/80 p-3 sm:p-4">
                    <div className="grid gap-2 lg:grid-cols-[minmax(220px,1fr)_160px_160px_auto] lg:items-end">
                        <label className="space-y-1">
                            <span className="block text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">Market</span>
                            <span className="inline-flex w-full items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2">
                                <span className={`h-2 w-2 rounded-full ${platformFilter ? 'bg-emerald-500' : 'bg-slate-300'}`} aria-hidden="true" />
                                <select
                                    id="dashboard-market"
                                    value={platformFilter}
                                    onChange={(event) => setPlatformFilter(normalizePlatformFilter(event.target.value))}
                                    className="w-full border-0 bg-transparent text-sm font-medium text-slate-700 focus:outline-none"
                                >
                                    <option value="">{'\u{1F30D}'}  All accessible markets</option>
                                    {platforms.map((platform) => (
                                        <option key={platform.platform_id} value={platform.platform_id}>
                                            {getCountryFlag(platform.country)}  {platform.platform_name}
                                        </option>
                                    ))}
                                </select>
                            </span>
                        </label>

                        <label className="space-y-1">
                            <span className="block text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">From</span>
                            <input
                                ref={fromDateInputRef}
                                type="date"
                                value={fromDate}
                                onChange={(event) => setFromDate(event.target.value)}
                                className="crm-input w-full"
                                aria-label="From date"
                            />
                        </label>

                        <label className="space-y-1">
                            <span className="block text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">To</span>
                            <input
                                type="date"
                                value={toDate}
                                onChange={(event) => setToDate(event.target.value)}
                                className="crm-input w-full"
                                aria-label="To date"
                            />
                        </label>

                        <div className="flex flex-wrap gap-1 lg:justify-end">
                            <button
                                type="button"
                                onClick={applyAllTimeWindow}
                                className="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                            >
                                All-time
                            </button>
                            <button
                                type="button"
                                onClick={() => applyRelativeDaysWindow(30)}
                                className="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                            >
                                Month
                            </button>
                            <button
                                type="button"
                                onClick={() => applyRelativeDaysWindow(7)}
                                className="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                            >
                                Week
                            </button>
                            {(platformFilter || !isThirtyDayRange) ? (
                                <button
                                    type="button"
                                    onClick={resetFilters}
                                    className="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                                >
                                    Reset
                                </button>
                            ) : null}
                        </div>
                    </div>

                    <div className="mt-3 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                        <span className="rounded border border-slate-200 bg-white px-2.5 py-1">
                            Range: <span className="crm-mono font-medium text-slate-700">{formatDate(appliedRangeFrom)}</span> to <span className="crm-mono font-medium text-slate-700">{formatDate(appliedRangeTo)}</span>
                        </span>
                        <span className="rounded border border-slate-200 bg-white px-2.5 py-1">
                            {isThirtyDayRange ? 'Default: last 30 days' : isAllTimeRange ? 'All-time range' : 'Custom range'}
                        </span>
                        {platformFilter ? (
                            <span className="rounded border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-emerald-700">
                                Market filter active
                            </span>
                        ) : null}
                    </div>

                    {hasDashboardError ? (
                        <DashboardErrorBanner message={dashboardErrorMessage} onRetry={() => refetch()} />
                    ) : null}
                </div>
            </section>

            <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                {metrics.map((m) => (
                    <MetricCard
                        key={m.key}
                        label={m.label}
                        value={m.value}
                        hint={m.hint}
                        subHint={m.subHint}
                        tone={m.tone}
                        onClick={m.onClick}
                        isLoading={isLoading}
                    />
                ))}
            </section>

            <p className="px-1 text-xs text-slate-500">Click any metric card to open the relevant action queue.</p>

            <ProfileMovementWidget
                data={profileMovementQuery.data}
                isLoading={profileMovementQuery.isLoading}
                errorMessage={profileMovementQuery.isError ? apiErrorMessage(profileMovementQuery.error, 'Profile movement could not be loaded for this scope right now.') : null}
                bucket={movementBucket}
                onBucketChange={setMovementBucket}
            />

            <section className="grid gap-4 xl:grid-cols-12">
                <div className="space-y-4 xl:col-span-8">
                    {widgetConfig.country_revenue ? (
                        <CountryRevenueWidget
                            data={countryRevenue}
                            fromDate={fromDate}
                            toDate={toDate}
                            rangeMode={countryRangeMode}
                            onSetWeek={() => applyRelativeDaysWindow(7)}
                            onSetMonth={() => applyRelativeDaysWindow(30)}
                            onSetCustom={() => fromDateInputRef.current?.focus()}
                            isLoading={countryRevenueQuery.isLoading}
                            errorMessage={countryRevenueErrorMessage}
                            currencyMode={reportingCurrency.displayMode}
                            targetCurrency={kpis.normalized_currency || reportingCurrency.targetCurrency}
                        />
                    ) : null}

                    <div className="grid gap-4 xl:grid-cols-2">
                        {widgetConfig.expiring_subs ? (
                        <SectionFrame
                            title="Expiring Subscriptions"
                            subtitle="Earliest renewals first"
                            action={(
                                <button
                                    type="button"
                                    onClick={() => navigate('/deals?status=active')}
                                    className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                                >
                                    View all
                                </button>
                            )}
                            footer={(
                                <PreviewFooter
                                    hiddenCount={hiddenExpiringCount}
                                    noun="expiring subscriptions"
                                    ctaLabel="Open subscriptions"
                                    onOpen={() => navigate('/deals?status=active')}
                                />
                            )}
                        >
                            {isLoading ? (
                                <LoadingRows />
                            ) : hasDashboardError ? (
                                <EmptyState message={dashboardDependencyErrorMessage} />
                            ) : expiringPreview.length > 0 ? (
                                <div className="space-y-2">
                                    {expiringPreview.map((deal) => (
                                        <button
                                            key={deal.id}
                                            type="button"
                                            onClick={() => deal.client && navigate(`/clients/${deal.client.id}`)}
                                            className="flex w-full items-center justify-between gap-3 rounded-md border border-slate-200 px-3.5 py-2.5 text-left transition hover:border-slate-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold text-slate-900">{deal.client?.name || 'Unknown client'}</p>
                                                <p className="truncate text-xs text-slate-500">{deal.product?.name || deal.plan_type}</p>
                                            </div>
                                            <div className="shrink-0 text-right">
                                                <p className="text-xs font-semibold text-amber-700">{formatExpiryWindow(deal.expires_at)}</p>
                                                <p className="mt-1 text-xs text-slate-400">{formatDate(deal.expires_at)}</p>
                                            </div>
                                        </button>
                                    ))}
                                </div>
                            ) : (
                                <EmptyState message="No subscriptions expiring soon." />
                            )}
                        </SectionFrame>
                        ) : null}

                        {widgetConfig.follow_ups ? (
                        <SectionFrame
                            title="Upcoming Follow-ups"
                            subtitle="Scheduled client callbacks due soon"
                            action={(
                                <div className="flex items-center gap-2">
                                    <span
                                        className="inline-flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 text-xs font-semibold text-slate-500"
                                        title="Follow-ups are notes with due dates created by agents. They help prevent missed callbacks."
                                    >
                                        ?
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => navigate('/clients')}
                                        className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                                    >
                                        Open clients
                                    </button>
                                </div>
                            )}
                            footer={(
                                <PreviewFooter
                                    hiddenCount={hiddenFollowUpCount}
                                    noun="follow-ups"
                                    ctaLabel="Open all follow-ups"
                                    onOpen={() => navigate('/clients')}
                                />
                            )}
                        >
                            {isLoading ? (
                                <LoadingRows />
                            ) : hasDashboardError ? (
                                <EmptyState message={dashboardDependencyErrorMessage} />
                            ) : followUpPreview.length > 0 ? (
                                <div className="space-y-2">
                                    {followUpPreview.map((note) => (
                                        <button
                                            key={note.id}
                                            type="button"
                                            onClick={() => note.client && navigate(`/clients/${note.client.id}`)}
                                            className="flex w-full items-start gap-3 rounded-md border border-slate-200 px-3.5 py-2.5 text-left transition hover:border-slate-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                                        >
                                            <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-slate-400" />
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-semibold text-slate-900">{note.client?.name || 'Unknown client'}</span>
                                                <span className="mt-0.5 block line-clamp-2 text-xs text-slate-500">{note.content}</span>
                                                <span className="mt-1.5 block text-[11px] text-slate-400">
                                                    {formatDate(note.follow_up_at)} • {formatRelativeTime(note.follow_up_at)}
                                                </span>
                                            </span>
                                        </button>
                                    ))}
                                </div>
                            ) : (
                                <EmptyState message="No pending follow-ups." />
                            )}
                        </SectionFrame>
                        ) : null}
                    </div>
                </div>

                <div className="space-y-4 xl:col-span-4">
                    {widgetConfig.revenue_by_package ? (
                        <RevenueByPackageWidget
                            platformFilter={platformFilter}
                            fromDate={appliedRangeFrom}
                            toDate={appliedRangeTo}
                            reportingCurrency={reportingCurrency}
                            onOpenReport={() => navigate('/reports')}
                        />
                    ) : null}

                    {widgetConfig.performance_pulse ? (
                        <SectionFrame title="Performance Pulse" subtitle="Health indicators for today">
                            {hasDashboardError ? (
                                <EmptyState message={dashboardDependencyErrorMessage} />
                            ) : (
                                <div className="space-y-4">
                                    <MetricProgress
                                        label="Payment match quality"
                                        helper={`${Math.round(matchQuality)}% matched this month`}
                                        value={matchQuality}
                                        tone="accent"
                                        tooltip="Percentage of successful payments in the selected window that are linked to a client."
                                    />
                                    <MetricProgress
                                        label="Lead backlog pressure"
                                        helper={`${pendingLeads.toLocaleString()} pending of ${totalLeads.toLocaleString()} leads`}
                                        value={leadBacklog}
                                        tone="warning"
                                        tooltip="Proportion of leads still in 'new' or 'contacted' status vs. total leads."
                                    />
                                    <MetricProgress
                                        label="Active client coverage"
                                        helper={`${activeClients.toLocaleString()} active profiles`}
                                        value={activeCoverage}
                                        tone="success"
                                        tooltip="Share of all client records that have an active (published) profile."
                                    />
                                </div>
                            )}
                        </SectionFrame>
                    ) : null}

                    {widgetConfig.profile_engagement ? (
                        <ProfileEngagementWidget
                            platformFilter={platformFilter}
                            fromDate={appliedRangeFrom}
                            toDate={appliedRangeTo}
                            onOpenProfile={(clientId) => navigate(`/clients/${clientId}?tab=analytics`)}
                            onOpenReport={() => navigate('/reports')}
                        />
                    ) : null}

                    {widgetConfig.retention_watch ? (
                        hasDashboardError ? (
                            <SectionFrame title="Retention Watch" subtitle="Churn signals">
                                <EmptyState message={dashboardDependencyErrorMessage} />
                            </SectionFrame>
                        ) : (
                            <RetentionWatchWidget
                                summary={retentionSummary}
                                isLoading={isLoading}
                                onOpenWatchlist={() => navigate(withMarketScope('/clients?retention_band=watch'))}
                            />
                        )
                    ) : null}

                    {widgetConfig.quick_stats ? (
                        hasDashboardError ? (
                            <SectionFrame title="Quick Stats" subtitle="Summary snapshot">
                                <EmptyState message={dashboardDependencyErrorMessage} />
                            </SectionFrame>
                        ) : (
                            <QuickStatsWidget
                                kpis={kpis}
                                activeCampaigns={data?.active_campaigns_count || 0}
                                isLoading={isLoading}
                            />
                        )
                    ) : null}

                    {widgetConfig.recent_activity ? (
                        hasDashboardError ? (
                            <SectionFrame title="Recent Activity" subtitle="Latest CRM events">
                                <EmptyState message={dashboardDependencyErrorMessage} />
                            </SectionFrame>
                        ) : (
                            <RecentActivityWidget
                                events={data?.recent_activity || []}
                                isLoading={isLoading}
                            />
                        )
                    ) : null}

                    {widgetConfig.comms_balance ? (
                        hasDashboardError ? (
                            <SectionFrame title="Comms Balance" subtitle="Delivery outcomes">
                                <EmptyState message={dashboardDependencyErrorMessage} />
                            </SectionFrame>
                        ) : (
                            <CommsBalanceWidget
                                stats={data?.comms_stats || {}}
                                isLoading={isLoading}
                            />
                        )
                    ) : null}
                </div>
            </section>

            <WeeklyPrioritiesPanel
                title="Weekly Operating Priorities"
                subtitle="CEO/admin priorities for this week, including overdue and completed work."
                audience="all"
                allowCreate={Boolean(user?.is_ceo || ['admin', 'sub_admin'].includes(user?.role))}
                markets={platforms}
            />
        </div>
    );
}

export default function Dashboard() {
    const navigate = useNavigate();
    const { user, isLoading } = useAuth();
    const { config: widgetConfig } = useDashboardWidgets();
    const [ceoViewMode, setCeoViewMode] = useState(() => {
        if (typeof window === 'undefined') return 'ceo';
        return window.localStorage.getItem(CEO_VIEW_MODE_STORAGE_KEY) || 'ceo';
    });

    const [ceoHasMounted, setCeoHasMounted] = useState(ceoViewMode !== 'admin');
    const dashboardScroll = useRef({ ceo: 0, admin: 0 });

    const setDashboardViewMode = (mode) => {
        const main = document.querySelector('main');
        dashboardScroll.current[ceoViewMode] = main?.scrollTop || 0;
        if (mode === 'ceo') setCeoHasMounted(true);
        setCeoViewMode(mode);
        if (typeof window !== 'undefined') {
            window.localStorage.setItem(CEO_VIEW_MODE_STORAGE_KEY, mode);
        }
        requestAnimationFrame(() => {
            if (main) main.scrollTop = dashboardScroll.current[mode] || 0;
        });
    };

    if (isLoading && !user) {
        return (
            <div className="space-y-4">
                <div className="h-64 animate-pulse rounded-[28px] bg-slate-200" />
                <div className="grid gap-4 xl:grid-cols-4">
                    {Array.from({ length: 4 }).map((_, index) => (
                        <div key={index} className="h-40 animate-pulse rounded-[24px] bg-slate-100" />
                    ))}
                </div>
            </div>
        );
    }

    if (user?.role === 'sales') {
        return <SalesDashboardView user={user} navigate={navigate} />;
    }

    if (user?.is_ceo) {
        return (
            <>
            {ceoHasMounted && <div hidden={ceoViewMode === 'admin'}><CeoDashboard user={user} onSwitchAdminView={() => setDashboardViewMode('admin')} /></div>}
            {ceoViewMode === 'admin' && <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">Admin view</p>
                        <p className="mt-1 text-sm text-slate-600">Standard operations dashboard is active.</p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setDashboardViewMode('ceo')}
                        className="rounded-md border border-teal-200 bg-teal-50 px-3 py-2 text-sm font-semibold text-teal-800 transition hover:bg-teal-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                    >
                        Switch to CEO view
                    </button>
                </div>
                {widgetConfig.ai_analyst ? <AiInsightsPanel user={user} /> : null}
                <OperationsDashboard user={user} />
            </div>}
            </>
        );
    }

    return (
        <div className="space-y-4">
            {widgetConfig.ai_analyst ? <AiInsightsPanel user={user} /> : null}
            <OperationsDashboard user={user} />
        </div>
    );
}
