import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import api from '../../services/api';

const button = 'inline-flex min-h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 disabled:cursor-not-allowed disabled:opacity-40';
const labels = { all: 'All activations', automatic: 'Automatic', staff: 'Customer service', unknown: 'Actor unknown' };
const reasons = { historical: 'Historical imports', funds_not_available: 'Reversed, disputed or unavailable funds', conflicting_evidence: 'Conflicting evidence', incomplete_reference_lookup: 'Incomplete reference checks', incomplete_payment_evidence: 'Missing payment amount or currency', missing_payment_time: 'Missing payment time', missing_activation_time: 'Missing confirmed activation time', invalid_timing: 'Activation before payment or future timing' };
const eatDate = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Nairobi', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
const timestamp = value => new Intl.DateTimeFormat('en-GB', { timeZone: 'Africa/Nairobi', dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
function duration(seconds) {
    if (seconds === null || seconds === undefined) return '—';
    const value = Math.round(seconds);
    if (value < 60) return `${value} sec`;
    if (value < 3600) return `${Math.floor(value / 60)} min${value % 60 ? ` ${value % 60} sec` : ''}`;
    if (value < 86400) return `${Math.floor(value / 3600)} h ${Math.floor(value % 3600 / 60)} min`;
    return `${Math.floor(value / 86400)} d ${Math.floor(value % 86400 / 3600)} h`;
}

function exportReport(report, platformId) {
    const lines = [['Payment activation SLA', 'Value'], ['Receiving market ID', platformId || 'All accessible markets'],
        ['Period', report.period], ['From EAT', report.window.from], ['To EAT (exclusive)', report.window.to], ['As of EAT', report.as_of],
        ['Target seconds', report.target_seconds], ...Object.entries(report.summary), ['Group', 'Activated', 'Within target', 'Over target', 'Within target %', 'Median seconds', 'Maximum seconds'],
        ...Object.entries(report.groups).map(([key, value]) => [labels[key], value.activated, value.within_target, value.over_target, value.within_target_percent, value.median_seconds, value.max_seconds]),
        ['Excluded from SLA', 'Count'], ...Object.entries(report.coverage.excluded).map(([key, value]) => [reasons[key], value]),
        ['Timing basis', 'Count'], ...Object.entries(report.coverage.timing_basis), ['Definitions', ''], ...Object.entries(report.definitions)];
    const csv = lines.map(row => row.map(value => {
        const text = String(value ?? '');
        return `"${(/^[=+\-@\t\r]/.test(text) ? "'" : '') + text.replaceAll('"', '""')}"`;
    }).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob(['\uFEFF', csv], { type: 'text/csv;charset=utf-8;' }));
    const link = document.createElement('a'); link.href = url; link.download = 'payment-activation-sla.csv'; link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export default function CollectionActivationSla({ platformId, userId }) {
    const [mode, setMode] = useState('today');
    const [from, setFrom] = useState(eatDate);
    const [to, setTo] = useState(eatDate);
    const [applied, setApplied] = useState({ period: 'today' });
    const [validation, setValidation] = useState('');
    const params = { ...applied, platform_id: platformId || undefined };
    const query = useQuery({ queryKey: ['collection-activation-sla', userId, params], enabled: !!applied,
        queryFn: async ({ signal }) => (await api.get('/crm/collections/activation-sla', { params, signal })).data,
        staleTime: 60000, retry: false, refetchOnWindowFocus: true });
    const report = applied ? query.data : null;
    const changed = mode === 'custom' && applied && (applied.date_from !== from || applied.date_to !== to);
    function selectPeriod(value) {
        setMode(value); setValidation('');
        setApplied(value === 'custom' ? null : { period: value });
    }
    function applyCustom(event) {
        event.preventDefault();
        if (!from || !to || to < from || to > eatDate()) { setValidation('Choose a start and end date, in order, up to today in EAT.'); return; }
        setValidation(''); setApplied({ period: 'custom', date_from: from, date_to: to });
    }
    const summary = report?.summary;
    const excluded = report ? Object.values(report.coverage.excluded).reduce((sum, value) => sum + value, 0) : 0;
    return <section aria-label="Payment activation SLA" className="mt-5 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
        <div className="flex flex-wrap items-start justify-between gap-3">
            <div><h3 className="text-sm font-semibold text-slate-900">Payment activation SLA</h3><p className="mt-1 max-w-2xl text-xs leading-relaxed text-slate-600">All captured incoming office payments for the selected receiving market. Receipt filters and pages do not change this report.</p></div>
            <div className="flex flex-wrap gap-2"><button type="button" className={button} disabled={!applied || query.isFetching} onClick={() => query.refetch()}>Refresh SLA</button><button type="button" className={button} disabled={!report || query.isError || query.isFetching || !!changed} onClick={() => exportReport(report, platformId)}>Export SLA</button></div>
        </div>
        <div className="mt-4 flex flex-wrap gap-1" role="group" aria-label="SLA period">{[['today', 'Today'], ['week', 'This week'], ['month', 'This month'], ['custom', 'Custom dates']].map(([value, label]) => <button key={value} type="button" aria-pressed={mode === value} onClick={() => selectPeriod(value)} className={`${button} ${mode === value ? '!border-teal-700 !bg-teal-700 !text-white hover:!bg-teal-800' : ''}`}>{label}</button>)}</div>
        {mode === 'custom' && <form onSubmit={applyCustom} noValidate className="mt-3 flex flex-wrap items-end gap-3"><label className="min-w-0 flex-1 text-xs text-slate-600 sm:flex-none">SLA from (EAT)<input type="date" className="crm-input mt-1 block w-full min-w-0" value={from} max={eatDate()} onChange={event => setFrom(event.target.value)} /></label><label className="min-w-0 flex-1 text-xs text-slate-600 sm:flex-none">SLA through (EAT)<input type="date" className="crm-input mt-1 block w-full min-w-0" value={to} min={from || undefined} max={eatDate()} onChange={event => setTo(event.target.value)} /></label><button type="submit" className={button}>Apply SLA dates</button><p className="w-full text-xs text-slate-500">Includes the whole end date, up to now. Weeks start Monday. {changed ? 'Dates changed; apply to update the report.' : ''}</p></form>}
        {validation && <p role="alert" className="mt-3 text-sm text-rose-800">{validation}</p>}
        {!applied && <p className="mt-4 text-sm text-slate-600">Choose custom dates and apply to calculate the SLA.</p>}
        {!!applied && query.isPending && <p role="status" className="mt-4 text-sm text-slate-600">Calculating the full-period SLA…</p>}
        {!!applied && query.isError && <p role="alert" className="mt-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">{query.error?.response?.data?.message || 'The SLA report could not be refreshed.'} Previous figures are hidden until a successful refresh. <button type="button" className="underline" onClick={() => query.refetch()}>Retry SLA</button></p>}
        {report && !query.isError && <div aria-busy={query.isFetching}>
            <p className="mt-4 text-xs leading-relaxed text-slate-500">{timestamp(report.window.from)} – {timestamp(report.window.to)} EAT · Updated {timestamp(report.as_of)} EAT{query.isFetching ? ' · Refreshing…' : ''}</p>
            {summary.captured === 0 ? <p className="mt-4 text-sm text-slate-700">No captured incoming payments in this period.</p> : <>
                <dl className="mt-4 grid gap-x-6 gap-y-4 border-y border-slate-200 py-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div><dt className="text-xs text-slate-600">Activated within 2 minutes</dt><dd className="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{summary.within_target_percent === null ? '—' : `${summary.within_target_percent}%`}</dd><dd className="mt-1 text-xs text-slate-500">{summary.within_target} of {summary.activated} measured activations</dd></div>
                    <div><dt className="text-xs text-slate-600">Still waiting for activation</dt><dd className={`mt-1 text-2xl font-semibold tabular-nums ${summary.waiting_overdue ? 'text-amber-800' : 'text-slate-900'}`}>{summary.waiting}</dd><dd className="mt-1 text-xs text-slate-600">{summary.waiting_overdue} over 2 minutes · Oldest {duration(summary.oldest_waiting_seconds)}</dd></div>
                    <div><dt className="text-xs text-slate-600">Median paid → active</dt><dd className="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{duration(summary.median_seconds)}</dd><dd className="mt-1 text-xs text-slate-500">Across every measured activation in the period</dd></div>
                    <div><dt className="text-xs text-slate-600">Slowest activation</dt><dd className="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{duration(summary.max_seconds)}</dd><dd className="mt-1 text-xs text-slate-600">{summary.over_target} completed over 2 minutes</dd></div>
                </dl>
                <p className="mt-3 text-xs leading-relaxed text-slate-600">The percentage covers measured completed activations. Waiting payments are shown separately and are never counted as passes.</p>
                <div className="mt-4 overflow-x-auto"><table className="w-full text-left text-xs"><caption className="sr-only">Full-period activation timing by execution type</caption><thead className="text-slate-500"><tr>{['Activation type', 'Measured', 'Within 2 min', 'Median', 'Slowest'].map(label => <th key={label} scope="col" className="whitespace-nowrap px-2 py-2 font-medium first:pl-0">{label}</th>)}</tr></thead><tbody className="divide-y divide-slate-100">{Object.entries(report.groups).filter(([key]) => key !== 'all').map(([key, value]) => <tr key={key}><th scope="row" className="whitespace-nowrap py-2 pr-2 font-medium text-slate-700">{labels[key]}</th><td className="px-2 py-2 tabular-nums">{value.activated}</td><td className="whitespace-nowrap px-2 py-2 tabular-nums">{value.within_target_percent === null ? '—' : `${value.within_target_percent}%`} <span className="text-slate-500">({value.within_target}/{value.activated})</span></td><td className="whitespace-nowrap px-2 py-2 tabular-nums">{duration(value.median_seconds)}</td><td className="whitespace-nowrap px-2 py-2 tabular-nums">{duration(value.max_seconds)}</td></tr>)}</tbody></table></div>
                {!summary.activated && <p className="mt-3 text-sm text-slate-700">No completed activations with usable timing evidence. Review waiting payments and report coverage.</p>}
            </>}
            <details className="mt-4 border-t border-slate-200 pt-3"><summary className="cursor-pointer py-1 text-xs font-medium text-slate-700">Coverage and definitions · {summary.captured} captured · {excluded} excluded from SLA</summary><div className="mt-3 space-y-2 text-xs leading-relaxed text-slate-600"><ul className="space-y-1">{Object.entries(report.coverage.excluded).map(([key, value]) => <li key={key}>{reasons[key]}: {value}</li>)}</ul><p>Timed from provider: {report.coverage.timing_basis.provider} · Phone arrival fallback: {report.coverage.timing_basis.phone_arrival}</p>{Object.entries(report.definitions).map(([key, value]) => <p key={key}>{value}</p>)}</div></details>
        </div>}
    </section>;
}
