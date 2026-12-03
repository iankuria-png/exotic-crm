import React from 'react';
import SectionFrame from '../SectionFrame';
import { getCountryFlag } from '../../utils/flags';
import { formatCurrency } from '../../utils/currency';
import { relativeTime } from './ceoFormatters';
import { REVENUE_PRODUCTS } from './RevenueCollectionsControls';

const LIMITS = [10, 20, 30];
const CHANNELS = [
    { key: 'all', label: 'All methods' },
    { key: 'self_service', label: 'Self-service' },
    { key: 'manual', label: 'Manual' },
    { key: 'other', label: 'Other' },
];

function SkeletonRows() {
    return (
        <div className="space-y-2">
            {Array.from({ length: 6 }).map((_, index) => (
                <div key={index} className="h-14 animate-pulse rounded-lg bg-slate-100" />
            ))}
        </div>
    );
}

export default function RecentPaymentsWidget({
    data,
    isLoading,
    errorMessage,
    onOpenPayment,
    limit = 10,
    onLimitChange,
    channel = 'all',
    onChannelChange,
    agentId = 'all',
    onAgentChange,
    product = 'all',
    onProductChange,
}) {
    const payments = data?.payments || [];
    const agents = data?.agents || [];
    const productLabel = REVENUE_PRODUCTS.find((item) => item.key === product)?.label || 'All products';

    return (
        <SectionFrame
            title={`Last ${limit} Payments`}
            subtitle="Completed payments, refreshed while the tab is active."
            className="overflow-hidden"
            headerClassName="flex-wrap [&>div:first-child]:min-w-[180px]"
            contentClassName="min-h-[360px]"
            action={(
                <div className="flex flex-wrap justify-end gap-2">
                    <div className="inline-flex rounded-md border border-slate-300 bg-white p-0.5" role="group" aria-label="Recent payments count">
                        {LIMITS.map((value) => (
                            <button
                                key={value}
                                type="button"
                                onClick={() => onLimitChange(value)}
                                className={`rounded px-2.5 py-1.5 text-xs font-semibold transition ${limit === value ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-50'}`}
                            >
                                {value}
                            </button>
                        ))}
                    </div>
                    <select
                        value={channel}
                        onChange={(event) => onChannelChange(event.target.value)}
                        className="h-8 rounded-md border border-slate-300 bg-white px-2 text-xs font-semibold text-slate-700 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-100"
                        aria-label="Payment channel"
                    >
                        {CHANNELS.map((item) => (
                            <option key={item.key} value={item.key}>{item.label}</option>
                        ))}
                    </select>
                    <select
                        value={agentId}
                        onChange={(event) => onAgentChange(event.target.value)}
                        className="h-8 min-w-[9.5rem] rounded-md border border-slate-300 bg-white px-2 text-xs font-semibold text-slate-700 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-100"
                        aria-label="Payment agent"
                    >
                        <option value="all">All agents</option>
                        {agents.map((agent) => (
                            <option key={agent.id} value={String(agent.id)}>{agent.name}</option>
                        ))}
                    </select>
                </div>
            )}
        >
            <div className="mb-3 flex flex-wrap gap-1.5" role="group" aria-label="Payment product">
                {REVENUE_PRODUCTS.map((item) => (
                    <button
                        key={item.key}
                        type="button"
                        aria-pressed={product === item.key}
                        onClick={() => onProductChange(item.key)}
                        className={`rounded-md border px-2.5 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 ${product === item.key ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50'}`}
                    >
                        {item.label}
                    </button>
                ))}
            </div>
            {isLoading ? (
                <SkeletonRows />
            ) : errorMessage ? (
                <div className="rounded-lg border border-dashed border-rose-200 bg-rose-50 px-4 py-8 text-center text-sm text-rose-700">{errorMessage}</div>
            ) : payments.length === 0 ? (
                <div className="rounded-lg border border-dashed border-slate-200 bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">{product === 'all' ? 'No completed payments yet.' : `No completed payments for ${productLabel.toLowerCase()} yet.`}</div>
            ) : (
                <div className="space-y-2">
                    {payments.map((payment) => (
                        <button
                            key={payment.id}
                            type="button"
                            onClick={() => onOpenPayment(payment)}
                            className="grid w-full grid-cols-[1fr_auto] gap-3 rounded-lg border border-slate-200 px-3 py-2.5 text-left transition hover:border-slate-300 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500"
                        >
                            <span className="min-w-0">
                                <span className="flex items-center gap-2">
                                    <span className="truncate text-sm font-semibold text-slate-900">{payment.visitor_paid ? `Visitor${payment.client?.name ? ` → ${payment.client.name}` : ''}` : (payment.client?.name || 'Unknown client')}</span>
                                    <span className="shrink-0 text-xs text-slate-500">
                                        {getCountryFlag(payment.market?.country)} {payment.market?.name || 'Market'}
                                    </span>
                                </span>
                                <span className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                                    <span>{relativeTime(payment.occurred_at)}</span>
                                    <span aria-hidden="true">|</span>
                                    <span>{payment.product || 'Subscription'}</span>
                                    <span aria-hidden="true">|</span>
                                    <span className="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{payment.channel?.label || 'Other'}</span>
                                    <span>{payment.method?.label || 'Unknown method'}</span>
                                    {payment.method?.subtitle ? <span>{payment.method.subtitle}</span> : null}
                                    {payment.agent?.name ? <span>Agent: {payment.agent.name}</span> : null}
                                </span>
                            </span>
                            <span className="text-right">
                                <span className="block text-sm font-semibold text-slate-900">{formatCurrency(payment.amount, payment.currency)}</span>
                                {payment.normalized_total !== null && payment.normalized_total !== undefined ? (
                                    <span className="block text-[11px] text-slate-500" title={`${formatCurrency(payment.amount, payment.currency)} native`}>
                                        {formatCurrency(payment.normalized_total, payment.normalized_currency)}
                                    </span>
                                ) : null}
                            </span>
                        </button>
                    ))}
                </div>
            )}
        </SectionFrame>
    );
}
