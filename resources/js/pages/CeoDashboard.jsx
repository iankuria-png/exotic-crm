import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import api from '../services/api';
import CountryRevenueWidget from '../components/dashboard/CountryRevenueWidget';
import RevenueByPackageWidget from '../components/dashboard/RevenueByPackageWidget';
import CeoHeader from '../components/dashboard/CeoHeader';
import CeoMetricStrip from '../components/dashboard/CeoMetricStrip';
import InsightStrip from '../components/dashboard/InsightStrip';
import MarketRevenuePieWidget from '../components/dashboard/MarketRevenuePieWidget';
import RevenueTrendWidget from '../components/dashboard/RevenueTrendWidget';
import RecentPaymentsWidget from '../components/dashboard/RecentPaymentsWidget';
import AgentPerformanceWidget from '../components/dashboard/AgentPerformanceWidget';
import ProfileEngagementWidget from '../components/dashboard/ProfileEngagementWidget';
import MarketHealthWidget from '../components/dashboard/MarketHealthWidget';
import ProfileMovementWidget from '../components/dashboard/ProfileMovementWidget';
import ScorecardArchiveModal from '../components/dashboard/ScorecardArchiveModal';
import ForecastModal from '../components/dashboard/forecast/ForecastModal';
import ForecastWidget from '../components/dashboard/forecast/ForecastWidget';
import WeeklyPrioritiesPanel from '../components/dashboard/WeeklyPrioritiesPanel';
import FxNormalizationNotice from '../components/FxNormalizationNotice';
import AiInsightsPanel from '../components/ai/AiInsightsPanel';
import useCeoReportingCurrency from '../hooks/useCeoReportingCurrency';
import useDashboardWidgets from '../hooks/useDashboardWidgets';
import useRevealOnce from '../hooks/useRevealOnce';
import { useToast } from '../components/ToastProvider';
import { marketLabel } from '../components/dashboard/ceoFormatters';

function toInputDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function defaultCustomRange() {
    const to = new Date();
    const from = new Date();
    from.setDate(to.getDate() - 29);
    return { from: toInputDate(from), to: toInputDate(to) };
}

function apiError(error, fallback) {
    return error?.response?.data?.message || fallback;
}

// The server answers heavy CEO requests from a short-lived cache. A response marked
// "stale" is being recomputed in the background, so ask again shortly for the fresh one.
const STALE_REFETCH_MS = 25_000;

function getCeoData(url, params, signal) {
    return api.get(url, { params, signal }).then((response) => ({
        body: response.data,
        stale: response.headers?.['x-dashboard-cache'] === 'stale',
    }));
}

const selectBody = (result) => result?.body;

function refetchWhenStale(interval) {
    return (query) => (query.state.data?.stale ? STALE_REFETCH_MS : interval);
}

function compactWindowLabel(window) {
    if (!window?.from || !window?.to) return 'Selected period';

    const formatDate = (value, includeYear = false) => {
        const [year, month, day] = String(value).slice(0, 10).split('-').map(Number);
        if (!year || !month || !day) return value;

        return new Intl.DateTimeFormat('en-GB', {
            day: 'numeric',
            month: 'short',
            ...(includeYear ? { year: 'numeric' } : {}),
        }).format(new Date(year, month - 1, day));
    };

    if (window.is_single_day || window.from === window.to) {
        return window.is_today ? `${formatDate(window.from, true)} (today, so far)` : formatDate(window.from, true);
    }

    const fromDate = new Date(...String(window.from).slice(0, 10).split('-').map((part, index) => index === 1 ? Number(part) - 1 : Number(part)));
    const toDate = new Date(...String(window.to).slice(0, 10).split('-').map((part, index) => index === 1 ? Number(part) - 1 : Number(part)));
    const sameYear = Number.isFinite(fromDate.getTime()) && Number.isFinite(toDate.getTime()) && fromDate.getFullYear() === toDate.getFullYear();

    return `${formatDate(window.from, !sameYear)} - ${formatDate(window.to, true)}`;
}

export default function CeoDashboard({ user, onSwitchAdminView }) {
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const toast = useToast();
    const reporting = useCeoReportingCurrency();
    const { config: widgetConfig } = useDashboardWidgets();
    const [horizon, setHorizon] = useState('30d');
    const [customRange, setCustomRange] = useState(defaultCustomRange);
    const [dayDate, setDayDate] = useState(() => toInputDate(new Date()));
    const [platformFilter, setPlatformFilter] = useState(null);
    const [focusedAgentId, setFocusedAgentId] = useState(null);
    const [trendMetric, setTrendMetric] = useState('revenue');
    const [trendBucket, setTrendBucket] = useState('auto');
    const [movementBucket, setMovementBucket] = useState('day');
    const [trendComparison, setTrendComparison] = useState(true);
    const [trendView, setTrendView] = useState('trend');
    const [revenueProduct, setRevenueProduct] = useState('all');
    const [recentLimit, setRecentLimit] = useState(10);
    const [recentChannel, setRecentChannel] = useState('all');
    const [recentAgentId, setRecentAgentId] = useState('all');
    const [recentProduct, setRecentProduct] = useState('all');
    const [engagementMarket, setEngagementMarket] = useState(null);
    const [scorecardModalOpen, setScorecardModalOpen] = useState(false);
    const [forecastModalOpen, setForecastModalOpen] = useState(false);
    const canUseScorecards = Boolean(user?.is_ceo || ['admin', 'sub_admin'].includes(user?.role));

    const queryParams = useMemo(() => ({
        horizon,
        ...(horizon === 'custom' ? { from: customRange.from, to: customRange.to } : {}),
        ...(horizon === 'today' ? { date: dayDate } : {}),
        ...(platformFilter ? { platform_id: platformFilter } : {}),
        ...reporting.queryParams,
    }), [customRange.from, customRange.to, dayDate, horizon, platformFilter, reporting.queryParams]);

    const marketsQuery = useQuery({
        queryKey: ['ceo-dashboard', 'markets'],
        queryFn: () => api.get('/crm/dashboard/my-markets').then((response) => response.data),
        staleTime: 120_000,
    });

    const scorecardsQuery = useQuery({
        queryKey: ['ceo-dashboard', 'scorecards'],
        queryFn: () => api.get('/crm/settings/ai/scorecards').then((response) => response.data),
        enabled: canUseScorecards,
        staleTime: 30_000,
    });

    const summaryQuery = useQuery({
        queryKey: ['ceo-dashboard', 'summary', queryParams],
        queryFn: ({ signal }) => getCeoData('/crm/dashboard/ceo/summary', queryParams, signal),
        select: selectBody,
        staleTime: 45_000,
        refetchInterval: refetchWhenStale(false),
    });

    // One product-revenue request feeds the cards, markets and the collections chart. The
    // analysis response is the card report plus collections, so a second call is not needed.
    const [analysisView, setAnalysisView] = useState('trend');
    useEffect(() => {
        if (trendView === 'trend' || trendView === 'peak') {
            setAnalysisView(trendView);
        }
    }, [trendView]);
    const reportParamsKey = JSON.stringify(queryParams);
    const productRevenueQuery = useQuery({
        queryKey: ['ceo-dashboard', 'product-revenue', queryParams, revenueProduct, trendBucket, analysisView],
        queryFn: ({ signal }) => getCeoData('/crm/dashboard/ceo/product-revenue', {
            ...queryParams, analysis: 1, product: revenueProduct, bucket: trendBucket, analysis_view: analysisView,
        }, signal),
        select: selectBody,
        // Changing only the chart's product/grouping keeps the (identical) card figures on screen.
        placeholderData: (previous, previousQuery) => (
            previousQuery && JSON.stringify(previousQuery.queryKey[2]) === reportParamsKey ? previous : undefined
        ),
        staleTime: 45_000,
        refetchInterval: refetchWhenStale(300_000),
    });
    const productError = productRevenueQuery.isError ? apiError(productRevenueQuery.error, 'Revenue could not be loaded. Try again.') : null;
    const openRevenueSources = () => {
        setTrendView('sources');
        requestAnimationFrame(() => {
            document.getElementById('revenue-tab-sources')?.focus({ preventScroll: true });
            document.getElementById('revenue-tab-sources')?.scrollIntoView({ behavior: 'instant', block: 'center' });
        });
    };

    // Below-the-fold sections request their data only when they are about to be seen.
    const [marketSectionRef, marketSectionVisible] = useRevealOnce();
    const [detailSectionRef, detailSectionVisible] = useRevealOnce();
    const [movementSectionRef, movementSectionVisible] = useRevealOnce();
    const [agentSectionRef, agentSectionVisible] = useRevealOnce();
    const [insightSectionRef, insightSectionVisible] = useRevealOnce();

    const marketPieQuery = useQuery({
        queryKey: ['ceo-dashboard', 'market-pie', queryParams],
        queryFn: ({ signal }) => getCeoData('/crm/dashboard/ceo/market-pie', queryParams, signal),
        select: selectBody,
        enabled: marketSectionVisible,
        staleTime: 45_000,
        refetchInterval: refetchWhenStale(false),
    });

    const collections = productRevenueQuery.isPlaceholderData ? undefined : productRevenueQuery.data?.collections;
    const collectionsLoading = productRevenueQuery.isLoading || productRevenueQuery.isPlaceholderData;

    const movementQuery = useQuery({
        queryKey: ['ceo-dashboard', 'profile-movement', queryParams, movementBucket],
        queryFn: () => api.get('/crm/dashboard/profile-movement', {
            params: {
                ...(platformFilter ? { platform_id: platformFilter } : {}),
                from: summaryQuery.data?.window?.from,
                to: summaryQuery.data?.window?.to,
                bucket: movementBucket,
            },
        }).then((response) => response.data),
        enabled: movementSectionVisible && Boolean(summaryQuery.data?.window?.from && summaryQuery.data?.window?.to),
        staleTime: 45_000,
    });

    const recentPaymentsQuery = useQuery({
        queryKey: ['ceo-dashboard', 'recent-payments', queryParams, recentLimit, recentChannel, recentAgentId, recentProduct],
        queryFn: ({ signal }) => getCeoData('/crm/dashboard/ceo/recent-payments', {
            ...queryParams,
            limit: recentLimit,
            channel: recentChannel,
            ...(recentAgentId !== 'all' ? { agent_id: recentAgentId } : {}),
            ...(recentProduct !== 'all' ? { product: recentProduct } : {}),
        }, signal),
        select: selectBody,
        enabled: detailSectionVisible,
        refetchInterval: refetchWhenStale(60_000),
        staleTime: 20_000,
    });

    useEffect(() => {
        if (recentAgentId === 'all' || !recentPaymentsQuery.data?.agents) {
            return;
        }

        const agentStillAvailable = recentPaymentsQuery.data.agents.some(
            (agent) => String(agent.id) === String(recentAgentId),
        );

        if (!agentStillAvailable) {
            setRecentAgentId('all');
        }
    }, [recentAgentId, recentPaymentsQuery.data?.agents]);

    const agentPerformanceQuery = useQuery({
        queryKey: ['ceo-dashboard', 'agent-performance', queryParams],
        queryFn: ({ signal }) => getCeoData('/crm/dashboard/ceo/agent-performance', queryParams, signal),
        select: selectBody,
        enabled: agentSectionVisible,
        staleTime: 60_000,
        refetchInterval: refetchWhenStale(false),
    });

    const marketHealthQuery = useQuery({
        queryKey: ['ceo-dashboard', 'market-health'],
        queryFn: () => api.get('/crm/dashboard/ceo/market-health').then((response) => response.data),
        staleTime: 45_000,
        refetchInterval: 60_000,
    });

    const marketOptions = Array.isArray(marketsQuery.data) ? marketsQuery.data : (marketsQuery.data?.markets || []);
    const selectedMarket = summaryQuery.data?.selected_market
        || marketOptions.find((market) => Number(market.id || market.platform_id) === Number(platformFilter))
        || null;
    const window = summaryQuery.data?.window || productRevenueQuery.data?.collections?.trend?.window;
    const normalizationMeta = summaryQuery.data?.metrics?.collected_revenue?.value?.normalization_meta;
    const aiInsightContext = useMemo(() => ({
        ...(window?.from ? { from: window.from } : {}),
        ...(window?.to ? { to: window.to } : {}),
        ...(platformFilter ? { platform_id: Number(platformFilter) } : {}),
        currency_mode: reporting.displayMode,
        reporting_currency: reporting.targetCurrency,
    }), [platformFilter, reporting.displayMode, reporting.targetCurrency, window?.from, window?.to]);
    const forecastParams = useMemo(() => ({
        ...(window?.from ? { from: window.from } : {}),
        ...(window?.to ? { to: window.to } : {}),
        ...(platformFilter ? { platform_id: platformFilter } : {}),
        horizon_days: 90,
    }), [platformFilter, window?.from, window?.to]);

    const handleMarketScope = (marketId) => {
        setPlatformFilter(marketId ? String(marketId) : null);
    };

    // Profile Engagement is a single-market widget (the backend report requires one platform_id),
    // so it carries its own market selector, decoupled from the global scope. It defaults to the
    // globally-scoped market when one is set, otherwise the first accessible market.
    const firstMarketId = marketOptions[0]
        ? String(marketOptions[0].id || marketOptions[0].platform_id)
        : null;
    const engagementPlatform = engagementMarket || platformFilter || firstMarketId;
    const engagementMarketOption = marketOptions.find(
        (market) => String(market.id || market.platform_id) === String(engagementPlatform),
    ) || null;
    const engagementMarketName = engagementMarketOption
        ? marketLabel({
            name: engagementMarketOption.name || engagementMarketOption.platform_name,
            country: engagementMarketOption.country || engagementMarketOption.platform_country,
        })
        : null;

    const checkNowMutation = useMutation({
        mutationFn: (marketId) => api.post(`/crm/dashboard/ceo/market-health/${marketId}/check`).then((response) => response.data),
        onSuccess: (response) => {
            if (response?.market) {
                queryClient.setQueryData(['ceo-dashboard', 'market-health'], (current) => {
                    if (!current?.markets) return current;
                    const markets = current.markets.map((market) => (
                        Number(market.id) === Number(response.market.id) ? response.market : market
                    ));
                    const healthy = markets.filter((market) => market.health_status === 'healthy').length;
                    const unconfigured = markets.filter((market) => market.health_status === 'unconfigured').length;
                    const down = markets.filter((market) => !['healthy', 'unconfigured'].includes(market.health_status)).length;

                    return {
                        ...current,
                        summary: {
                            total: markets.length,
                            healthy,
                            down,
                            unconfigured,
                        },
                        markets,
                    };
                });
            }
            queryClient.invalidateQueries({ queryKey: ['ceo-dashboard', 'market-health'] });
            toast.success('Market health refreshed.');
        },
        onError: (error) => {
            toast.error(error?.response?.data?.message || 'Market health check failed.');
        },
    });

    const syncMutation = useMutation({
        mutationFn: (marketId) => api.post(`/crm/markets/${marketId}/sync`, {
            reason: 'CEO dashboard market health sync',
        }).then((response) => response.data),
        onSuccess: (response) => {
            queryClient.invalidateQueries({ queryKey: ['ceo-dashboard', 'market-health'] });
            toast[response?.reused_run ? 'warning' : 'success'](
                response?.message || (response?.reused_run ? 'A market sync is already running.' : 'Market sync has been queued.')
            );
        },
        onError: (error) => {
            toast.error(error?.response?.data?.message || error?.response?.data?.error || 'Market sync failed.');
        },
    });

    const generateScorecardMutation = useMutation({
        mutationFn: (weekStart) => api.post('/crm/settings/ai/scorecards/generate', {
            week_start: weekStart,
        }).then((response) => response.data),
        onSuccess: (response) => {
            queryClient.setQueryData(['ceo-dashboard', 'scorecards'], response);
            queryClient.invalidateQueries({ queryKey: ['ai-briefing-history'] });
            toast.success('Scorecard generated.');
        },
        onError: (error) => {
            toast.error(error?.response?.data?.message || 'Could not generate that scorecard.');
        },
    });

    const openScorecard = (url) => {
        if (!url) {
            toast.error('This scorecard does not have a share link yet.');
            return;
        }

        navigate(url);
    };

    const engagementSwitcher = (
        <select
            value={engagementPlatform || ''}
            onChange={(event) => setEngagementMarket(event.target.value || null)}
            disabled={marketOptions.length === 0}
            className="h-10 w-full min-w-0 rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-100 disabled:cursor-not-allowed disabled:opacity-60 sm:h-9 sm:w-auto sm:min-w-[200px]"
            aria-label="Profile engagement market"
        >
            {marketOptions.length === 0 ? <option value="">No markets available</option> : null}
            {marketOptions.map((market) => (
                <option key={market.id || market.platform_id} value={market.id || market.platform_id}>
                    {marketLabel({
                        name: market.name || market.platform_name,
                        country: market.country || market.platform_country,
                    })}
                </option>
            ))}
        </select>
    );

    return (
        <div className="space-y-4">
            <CeoHeader
                user={user}
                horizon={horizon}
                onHorizonChange={setHorizon}
                customRange={customRange}
                onCustomRangeChange={setCustomRange}
                dayDate={dayDate}
                onDayDateChange={setDayDate}
                window={window}
                selectedMarket={selectedMarket}
                markets={marketOptions}
                platformFilter={platformFilter}
                onPlatformChange={handleMarketScope}
                reporting={reporting}
                onSwitchAdmin={onSwitchAdminView}
                scorecardSummary={scorecardsQuery.data}
                scorecardsLoading={scorecardsQuery.isLoading}
                onOpenScorecards={canUseScorecards ? () => setScorecardModalOpen(true) : null}
                onOpenForecast={() => setForecastModalOpen(true)}
            />

            <ForecastModal
                open={forecastModalOpen}
                onClose={() => setForecastModalOpen(false)}
                params={forecastParams}
                currency={reporting.targetCurrency}
            />

            {canUseScorecards ? (
                <ScorecardArchiveModal
                    open={scorecardModalOpen}
                    data={scorecardsQuery.data}
                    isLoading={scorecardsQuery.isLoading}
                    isError={scorecardsQuery.isError}
                    onClose={() => setScorecardModalOpen(false)}
                    onRetry={() => scorecardsQuery.refetch()}
                    onOpenScorecard={openScorecard}
                    onGenerate={(weekStart) => generateScorecardMutation.mutate(weekStart)}
                    generatingWeek={generateScorecardMutation.isPending ? generateScorecardMutation.variables : null}
                />
            ) : null}

            <div className="flex flex-wrap items-center justify-between gap-2 px-1 text-xs text-slate-500">
                <span>Window: <span className="font-semibold text-slate-700">{compactWindowLabel(window)}</span></span>
                <FxNormalizationNotice meta={normalizationMeta} />
            </div>

            <CeoMetricStrip
                productRevenue={productRevenueQuery.data}
                productLoading={productRevenueQuery.isLoading}
                productError={productError}
                onRetryRevenue={() => productRevenueQuery.refetch()}
                onOpenSources={openRevenueSources}
                metrics={summaryQuery.data?.metrics || {}}
                reporting={reporting}
                isLoading={summaryQuery.isLoading}
                onOpen={(href) => navigate(href)}
            />

            <InsightStrip
                insights={summaryQuery.data?.insights || []}
                isLoading={summaryQuery.isLoading}
                onMarketClick={handleMarketScope}
                onAgentClick={setFocusedAgentId}
                onOpen={(href) => navigate(href)}
            />

            <RevenueTrendWidget
                data={collections?.trend}
                collections={collections}
                product={revenueProduct}
                onProductChange={setRevenueProduct}
                asOf={productRevenueQuery.data?.as_of}
                onRetryCollections={() => productRevenueQuery.refetch()}
                isLoading={collectionsLoading}
                errorMessage={productRevenueQuery.isError ? apiError(productRevenueQuery.error, 'Revenue collections could not be loaded.') : null}
                currency={collections?.selected?.normalized_currency || reporting.targetCurrency}
                metric={trendMetric}
                onMetricChange={setTrendMetric}
                bucket={trendBucket}
                onBucketChange={setTrendBucket}
                showComparison={trendComparison}
                onShowComparisonChange={setTrendComparison}
                customerMix={summaryQuery.data?.customer_mix}
                view={trendView}
                onViewChange={setTrendView}
                productRevenue={productRevenueQuery.data}
                productLoading={productRevenueQuery.isLoading}
                productError={productError}
                onRetryRevenue={() => productRevenueQuery.refetch()}
                displayMode={reporting.displayMode}
                peakHoursData={collections?.peak_hours}
                peakHoursLoading={collectionsLoading}
                peakHoursError={productRevenueQuery.isError ? apiError(productRevenueQuery.error, 'Peak-hours data could not be loaded.') : null}
            />

            <div ref={marketSectionRef}>
                <MarketRevenuePieWidget
                    data={marketPieQuery.data}
                    reporting={reporting}
                    isLoading={!marketSectionVisible || marketPieQuery.isLoading}
                    errorMessage={marketPieQuery.isError ? apiError(marketPieQuery.error, 'Market revenue could not be loaded.') : null}
                    onSelectMarket={handleMarketScope}
                    selectedMarket={selectedMarket}
                    onClearMarket={() => handleMarketScope(null)}
                />
            </div>

            <section ref={detailSectionRef} className="grid gap-4 xl:grid-cols-12">
                <div className="space-y-4 xl:col-span-7">
                    <CountryRevenueWidget
                        productRevenue={productRevenueQuery.data}
                        productLoading={productRevenueQuery.isLoading}
                        productError={productError}
                        onRetryRevenue={() => productRevenueQuery.refetch()}
                        fromDate={window?.from || customRange.from}
                        toDate={window?.to || customRange.to}
                        rangeMode="custom"
                        currencyMode={reporting.displayMode}
                        targetCurrency={reporting.targetCurrency}
                        title="Top Performing Markets"
                        hideOwnControls
                    />

                    <RevenueByPackageWidget
                        platformFilter={platformFilter}
                        fromDate={window?.from || customRange.from}
                        toDate={window?.to || customRange.to}
                        reportingCurrency={reporting}
                        onOpenReport={() => navigate('/reports')}
                        active={detailSectionVisible}
                    />
                </div>

                <div className="space-y-4 xl:col-span-5">
                    <RecentPaymentsWidget
                        data={recentPaymentsQuery.data}
                        isLoading={!detailSectionVisible || recentPaymentsQuery.isLoading}
                        errorMessage={recentPaymentsQuery.isError ? apiError(recentPaymentsQuery.error, 'Recent payments could not be loaded.') : null}
                        onOpenPayment={(payment) => navigate(`/payments?search=${payment.id}${payment.visitor_paid ? `&purpose=${payment.product_key}` : ''}`)}
                        limit={recentLimit}
                        onLimitChange={setRecentLimit}
                        channel={recentChannel}
                        onChannelChange={setRecentChannel}
                        agentId={recentAgentId}
                        onAgentChange={setRecentAgentId}
                        product={recentProduct}
                        onProductChange={setRecentProduct}
                    />
                    <ForecastWidget
                        params={forecastParams}
                        currency={reporting.targetCurrency}
                        onOpen={() => setForecastModalOpen(true)}
                    />
                </div>
            </section>

            <div ref={movementSectionRef}>
                <ProfileMovementWidget
                    data={movementQuery.data}
                    summaryMetrics={summaryQuery.data?.metrics}
                    isLoading={!movementQuery.data && (!movementSectionVisible || movementQuery.isLoading || summaryQuery.isLoading)}
                    errorMessage={movementQuery.isError ? apiError(movementQuery.error, 'Profile movement could not be loaded.') : null}
                    bucket={movementBucket}
                    onBucketChange={setMovementBucket}
                />
            </div>

            <div ref={agentSectionRef}>
                <AgentPerformanceWidget
                    data={agentPerformanceQuery.data}
                    reporting={reporting}
                    isLoading={!agentSectionVisible || agentPerformanceQuery.isLoading}
                    errorMessage={agentPerformanceQuery.isError ? apiError(agentPerformanceQuery.error, 'Agent performance could not be loaded.') : null}
                    focusedAgentId={focusedAgentId}
                    onOpenTeam={() => navigate('/team')}
                />
            </div>

            <MarketHealthWidget
                data={marketHealthQuery.data}
                isLoading={marketHealthQuery.isLoading}
                errorMessage={marketHealthQuery.isError ? apiError(marketHealthQuery.error, 'Market health could not be loaded.') : null}
                onCheckNow={(marketId) => checkNowMutation.mutate(marketId)}
                onSync={(marketId) => syncMutation.mutate(marketId)}
                checkingId={checkNowMutation.isPending ? checkNowMutation.variables : null}
                syncingId={syncMutation.isPending ? syncMutation.variables : null}
            />

            {widgetConfig.ai_analyst ? (
                <div ref={insightSectionRef}>
                    {insightSectionVisible ? <AiInsightsPanel user={user} context={aiInsightContext} showHeadline /> : <div className="min-h-[160px]" aria-hidden="true" />}
                </div>
            ) : null}

            <ProfileEngagementWidget
                platformFilter={engagementPlatform}
                fromDate={window?.from || customRange.from}
                toDate={window?.to || customRange.to}
                onOpenProfile={(clientId) => navigate(`/clients/${clientId}?tab=analytics`)}
                onOpenReport={() => navigate('/reports')}
                headerControl={engagementSwitcher}
                subtitle={engagementMarketName
                    ? `WordPress profile performance for ${engagementMarketName} across the selected window. Deltas compare against the previous matching window.`
                    : undefined}
            />

            <WeeklyPrioritiesPanel
                title="CEO Priority Board"
                subtitle="This week's decisions, metric targets, and overdue follow-through in one operating queue."
                audience="all"
                allowCreate={Boolean(user?.is_ceo || ['admin', 'sub_admin'].includes(user?.role))}
                markets={marketOptions}
            />

            <div className="flex justify-end px-1">
                <button
                    type="button"
                    onClick={onSwitchAdminView}
                    className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                >
                    Switch to Admin view
                </button>
            </div>
        </div>
    );
}
