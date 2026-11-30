import React, { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import api from '../../services/api';
import { formatCurrency } from '../../utils/currency';

const label = (value) => String(value || '').replace(/_/g, ' ').replace(/\b\w/g, (character) => character.toUpperCase());
const eatNow = () => new Date(Date.now() + 3 * 3600000).toISOString().slice(0, 16);
const dateBefore = (date, days) => new Date(Date.parse(`${date}T12:00:00+03:00`) - days * 86400000).toISOString().slice(0, 10);
const parameters = (form) => Object.fromEntries(Object.entries({ ...form, from: `${form.from}:00+03:00`, to: `${form.to}:00+03:00` }).filter(([, value]) => value !== ''));
const inputClass = 'crm-input min-h-11 w-full min-w-0';
const windowLabel = (window) => `${window.from_local.slice(0, 16).replace('T', ' ')} → ${window.to_local.slice(0, 16).replace('T', ' ')} EAT`;

function Money({ value }) {
    return <div className="space-y-0.5 tabular-nums"><p className="whitespace-nowrap font-semibold text-slate-900">{value?.normalized_total == null ? 'USD unavailable' : formatCurrency(value.normalized_total, 'USD')}</p>{Object.entries(value?.source_breakdown || {}).filter(([currency]) => currency !== 'USD').map(([currency, amount]) => <p className="text-xs text-slate-500" key={currency}>{formatCurrency(amount, currency)}</p>)}</div>;
}

function Breakdown({ title, rows, name }) {
    return <div className="min-w-0"><h4 className="mb-2 text-sm font-semibold text-slate-800">{title}</h4>{rows?.length ? <div className="overflow-x-auto rounded-lg border border-slate-200"><table className="min-w-full text-left text-sm"><thead className="bg-slate-50 text-xs text-slate-500"><tr><th className="px-3 py-2">{title}</th><th className="px-3 py-2">New cash</th><th className="px-3 py-2 text-right">Cash transactions</th></tr></thead><tbody className="divide-y divide-slate-100">{rows.map((row, index) => <tr key={index}><th className="px-3 py-3 font-medium">{name(row)}</th><td className="px-3 py-3"><Money value={row.new_cash} /></td><td className="px-3 py-3 text-right tabular-nums">{row.new_cash.payments_count.toLocaleString()}</td></tr>)}</tbody></table></div> : <p className="rounded-lg bg-slate-50 px-3 py-4 text-sm text-slate-500">No matching payments in this window.</p>}</div>;
}

function exportCsv(data) {
    const cells = (row) => row.map((value) => {
        const text = typeof value === 'string' && /^[=+\-@\t\r]/.test(value) ? `'${value}` : String(value ?? '');
        return `"${text.replace(/"/g, '""')}"`;
    }).join(',');
    const rows = [['Section', 'Window EAT / Label', 'New cash USD', 'Native new cash', 'Earned-service value USD', 'Cash transactions', 'Successful service records', 'Selected cash change %']];
    for (const window of data.windows) {
        const append = (section, name, row) => rows.push([section, name, row.new_cash.normalized_total ?? 'Unavailable', JSON.stringify(row.new_cash.source_breakdown), row.earned_services.normalized_total ?? 'Unavailable', row.new_cash.payments_count, row.earned_services.payments_count, row.selected_cash_change_percent ?? '']);
        append(window.key, windowLabel(window.window), window);
        append(`${window.key}: subscriptions/renewals`, 'Subscription service, not visitor unlocks', window.subscription_revenue);
        append(`${window.key}: visitor unlocks`, 'Visitor contact unlock', window.visitor_unlocks);
        for (const [section, key] of [['countries', 'country'], ['platforms', 'name'], ['employees', 'name'], ['categories', 'category'], ['methods', 'method']]) for (const row of window[section]) append(`${window.key}: ${section}`, row[key], row);
    }
    rows.push(['Definitions', JSON.stringify(data.definitions)]);
    rows.push(['Filters', JSON.stringify(data.filters)]);
    for (const window of data.windows) rows.push([`${window.key}: coverage`, JSON.stringify(window.coverage)]);
    const blob = new Blob(['\uFEFF' + rows.map(cells).join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a'); anchor.href = url; anchor.download = 'intraday-revenue-eat.csv'; anchor.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export default function IntradayRevenueReport({ platforms = [] }) {
    const [form, setForm] = useState(() => {
        const end = eatNow();
        return { from: `${end.slice(0, 10)}T00:00`, to: end, country: '', platform_id: '', employee_id: '', method: '', category: '', compare_dates: [] };
    });
    const [applied, setApplied] = useState(null);
    const [validation, setValidation] = useState('');
    const [activeWindow, setActiveWindow] = useState('selected');
    const set = (key, value) => setForm((current) => ({ ...current, [key]: value }));
    const report = useQuery({
        queryKey: ['intraday-revenue-report', applied],
        queryFn: () => api.get('/crm/reports/intraday', { params: applied }).then((response) => response.data),
        enabled: Boolean(applied), retry: false,
    });
    const data = report.data;
    const shownWindow = data?.windows.find((window) => window.key === activeWindow) || data?.windows[0];
    const availablePlatforms = data?.options.platforms || platforms;
    const countries = useMemo(() => [...new Set(availablePlatforms.map((platform) => platform.country).filter(Boolean))].sort(), [availablePlatforms]);
    const scopedPlatforms = availablePlatforms.filter((platform) => !form.country || platform.country?.toLowerCase() === form.country.toLowerCase());
    const dirty = applied && JSON.stringify(parameters(form)) !== JSON.stringify(applied);
    const error = validation || report.error?.response?.data?.message || report.error?.message;
    const selected = data?.windows[0];
    const apply = (event) => {
        event.preventDefault();
        if (!form.from || !form.to || form.to <= form.from) { setValidation('Choose an end time after the start time.'); return; }
        if (form.compare_dates.some((date) => !date) || new Set(form.compare_dates).size !== form.compare_dates.length) { setValidation('Choose a different valid date for each comparison.'); return; }
        setValidation(''); setActiveWindow('selected');
        const next = parameters(form);
        if (JSON.stringify(next) === JSON.stringify(applied)) report.refetch(); else setApplied(next);
    };

    return <section className="crm-surface min-w-0" aria-labelledby="intraday-title">
        <header className="crm-panel-header flex flex-wrap items-start justify-between gap-3"><div><h3 id="intraday-title" className="crm-panel-title">Intraday revenue</h3><p className="crm-panel-subtitle">Compare collections within the same working hours. All times are EAT · Africa/Nairobi (UTC+3).</p></div><button type="button" disabled={!data || report.isFetching || Boolean(report.error)} className="crm-btn-secondary disabled:opacity-50" onClick={() => exportCsv(data)}>Export intraday CSV</button></header>
        <div className="space-y-5 p-4">
            <form onSubmit={apply} className="space-y-3">
                <div className="grid min-w-0 gap-3 sm:grid-cols-2"><label className="min-w-0 text-xs font-medium text-slate-600">Start date and time · EAT<input className={`${inputClass} mt-1`} aria-label="Intraday start EAT" type="datetime-local" required value={form.from} onChange={(event) => set('from', event.target.value)} /></label><label className="min-w-0 text-xs font-medium text-slate-600">End date and time · EAT<input className={`${inputClass} mt-1`} aria-label="Intraday end EAT" type="datetime-local" required value={form.to} onChange={(event) => set('to', event.target.value)} /></label></div>
                <p className="text-xs text-slate-500">Start is included; end is excluded. Choose past or elapsed times, up to 366 days. Reports here use payment completion time, with confirmed/created time as fallback.</p>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <label className="text-xs font-medium text-slate-600">Country<select className={`${inputClass} mt-1`} value={form.country} onChange={(event) => setForm((current) => ({ ...current, country: event.target.value, platform_id: '', employee_id: '', method: '' }))}><option value="">All accessible countries</option>{countries.map((country) => <option key={country}>{country}</option>)}</select></label>
                    <label className="text-xs font-medium text-slate-600">Website<select className={`${inputClass} mt-1`} value={form.platform_id} onChange={(event) => set('platform_id', event.target.value)}><option value="">All accessible websites</option>{scopedPlatforms.map((platform) => <option key={platform.platform_id ?? platform.id} value={platform.platform_id ?? platform.id}>{platform.platform_name ?? platform.name}</option>)}</select></label>
                    <label className="text-xs font-medium text-slate-600">Assigned employee<select className={`${inputClass} mt-1`} value={form.employee_id} onChange={(event) => set('employee_id', event.target.value)}><option value="">All employees / unassigned</option>{data?.options.employees.map((employee) => <option key={employee.id} value={employee.id}>{employee.name}</option>)}</select></label>
                    <label className="text-xs font-medium text-slate-600">Payment provider / source<select className={`${inputClass} mt-1`} value={form.method} onChange={(event) => set('method', event.target.value)}><option value="">All payment sources</option>{data?.options.methods.map((method) => <option key={method} value={method}>{label(method)}</option>)}</select></label>
                    <label className="text-xs font-medium text-slate-600">Revenue category<select className={`${inputClass} mt-1`} value={form.category} onChange={(event) => set('category', event.target.value)}><option value="">All service categories</option>{['subscription', 'renewal', 'contact_unlock', 'premium_content_sale', 'send_love', 'tour_pass', 'monetize_pass', 'other_paid_service'].map((category) => <option key={category} value={category}>{label(category)}</option>)}</select></label>
                </div>
                <p className="text-xs text-slate-500">Run the window to load its available countries, employees and payment sources. Employee attribution uses the current owner of the linked subscription deal; visitor unlocks remain separate.</p>
                <div className="rounded-lg border border-slate-200 bg-slate-50 p-3"><div className="flex flex-wrap items-center justify-between gap-2"><div><p className="text-sm font-medium text-slate-700">Compare the same hours on other dates</p><p className="text-xs text-slate-500">Each date keeps the same start time and duration, including overnight windows.</p></div><div className="flex flex-wrap gap-2"><button className="crm-btn-secondary text-xs" type="button" onClick={() => set('compare_dates', [7, 14, 21].map((days) => dateBefore(form.from.slice(0, 10), days)))} disabled={!form.from}>Previous three weeks</button><button className="crm-btn-secondary text-xs disabled:opacity-50" type="button" disabled={form.compare_dates.length >= 4} onClick={() => set('compare_dates', [...form.compare_dates, ''])}>Add comparison</button></div></div><div className="mt-2 flex flex-wrap gap-2">{form.compare_dates.map((date, index) => <div className="flex min-w-0 items-center gap-1" key={index}><label className="sr-only" htmlFor={`intraday-comparison-${index}`}>Comparison date {index + 1}</label><input id={`intraday-comparison-${index}`} className="crm-input min-h-11 w-40" type="date" required value={date} onChange={(event) => set('compare_dates', form.compare_dates.map((value, at) => at === index ? event.target.value : value))} /><button type="button" aria-label={`Remove comparison ${index + 1}`} className="min-h-11 min-w-11 rounded-lg text-slate-500 hover:bg-white" onClick={() => set('compare_dates', form.compare_dates.filter((_, at) => at !== index))}>×</button></div>)}</div></div>
                <div className="flex flex-wrap items-center gap-3"><button className="crm-btn-primary disabled:opacity-50" type="submit" disabled={report.isFetching}>{report.isFetching ? 'Loading report…' : 'Run intraday report'}</button>{dirty && <p className="text-xs text-amber-700">Filters changed. Run the report to apply them.</p>}</div>
            </form>
            {error && <div role="alert" className="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">{error}</div>}
            <div aria-live="polite">{report.isFetching ? <p role="status" className="py-4 text-sm text-slate-500">Loading exact-time collections…</p> : !applied ? <p className="rounded-lg bg-slate-50 p-4 text-sm text-slate-500">Choose the reporting window, then run the report. Daily analytics below retain their own date controls.</p> : null}</div>
            {data && !report.error && !report.isFetching && <div className="space-y-4">
                <p className="text-xs text-slate-500">New cash and earned-service value are different measures. USD uses cached historical rates; original currencies are retained. Scroll the table horizontally to view all columns.</p><div tabIndex={0} className="overflow-x-auto rounded-lg border border-slate-200" aria-label="Intraday comparison table"><table aria-label="Intraday revenue comparison" className="min-w-full text-left text-sm"><thead className="bg-slate-50 text-xs text-slate-500"><tr><th className="px-3 py-2">Reporting window · EAT</th><th className="px-3 py-2">New cash</th><th className="px-3 py-2">Earned-service value</th><th className="px-3 py-2">Cash transactions / service records</th><th className="px-3 py-2">Selected cash vs this window</th></tr></thead><tbody className="divide-y divide-slate-100">{data.windows.map((window) => <tr key={window.key} className={window.key === 'selected' ? 'bg-cyan-50/50' : ''}><th className="whitespace-nowrap px-3 py-3 font-medium"><span className="block text-xs text-slate-500">{window.key === 'selected' ? 'Selected' : 'Comparison'}</span>{windowLabel(window.window)}</th><td className="px-3 py-3"><Money value={window.new_cash} /></td><td className="px-3 py-3"><Money value={window.earned_services} /></td><td className="px-3 py-3 tabular-nums">{window.new_cash.payments_count.toLocaleString()} / {window.earned_services.payments_count.toLocaleString()}</td><td className="px-3 py-3 tabular-nums">{window.selected_cash_change_percent == null ? '—' : `${window.selected_cash_change_percent > 0 ? '+' : ''}${window.selected_cash_change_percent}%`}</td></tr>)}</tbody></table></div>
                {selected?.earned_services.payments_count === 0 && <p className="rounded-lg bg-slate-50 p-3 text-sm text-slate-600">No matching successful service-payment records in the selected window.</p>}
                <div className="grid gap-3 sm:grid-cols-2"><div className="rounded-lg border border-slate-200 p-3"><h4 className="mb-1 text-xs font-medium text-slate-500">Selected: subscription / renewal new cash</h4><Money value={selected.subscription_revenue.new_cash} /></div><div className="rounded-lg border border-slate-200 p-3"><h4 className="mb-1 text-xs font-medium text-slate-500">Selected: visitor contact-unlock new cash</h4><Money value={selected.visitor_unlocks.new_cash} /></div></div>
                <label className="flex flex-wrap items-center gap-2 text-sm font-medium text-slate-700">Break down window<select className="crm-select max-w-full" aria-label="Breakdown window" value={shownWindow.key} onChange={(event) => setActiveWindow(event.target.value)}>{data.windows.map((window) => <option key={window.key} value={window.key}>{window.key === 'selected' ? 'Selected' : 'Comparison'} · {windowLabel(window.window)}</option>)}</select></label>
                <div className="grid min-w-0 gap-5 xl:grid-cols-2"><Breakdown title="Country" rows={shownWindow.countries} name={(row) => row.country} /><Breakdown title="Website" rows={shownWindow.platforms} name={(row) => row.name} /><Breakdown title="Subscription employee attribution" rows={shownWindow.employees} name={(row) => row.name} /><Breakdown title="Revenue category" rows={shownWindow.categories} name={(row) => label(row.category)} /></div>
                <details className="rounded-lg border border-slate-200 p-3 text-xs text-slate-500"><summary className="cursor-pointer font-medium text-slate-700">Definitions and report coverage</summary><div className="mt-3 space-y-2">{Object.entries(data.definitions).map(([key, value]) => <p key={key}><strong>{label(key)}:</strong> {value}</p>)}<p>Shown window: {shownWindow.coverage.fx_missing_payment_count} payments without USD rates; {shownWindow.coverage.fx_stale_payment_count} using an earlier cached rate; {shownWindow.coverage.unknown_funding_count} with unknown funding; {shownWindow.coverage.ambiguous_receipts_before_detail_filters.payments_count} ambiguous receipt records excluded before detail filters.</p><p>Generated {data.as_of.replace('T', ' ')}.</p></div></details>
            </div>}
        </div>
    </section>;
}
