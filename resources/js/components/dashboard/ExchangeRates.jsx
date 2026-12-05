import React, { useRef } from 'react';
import { cashWindow } from './ProductRevenueView';
import './exchangeRates.css';

const GROUPS = [
    { basis: 'missing', title: 'No rate found', note: 'These payments could not be converted, so the total is unavailable until a rate arrives.' },
    { basis: 'fallback', title: 'Fallback rate', note: 'No central bank rate was available, so a market rate was used.' },
    { basis: 'manual', title: 'Entered by staff', note: 'A rate saved in CRM settings replaced the published one.' },
    { basis: 'official', title: 'Central bank rates' },
    { basis: 'market', title: 'Market rates', note: 'Central bank rates apply to USD reporting from 1 December 2026.' },
    { basis: 'no_conversion', title: 'No conversion needed' },
];

const names = typeof Intl.DisplayNames === 'function' ? new Intl.DisplayNames(['en'], { type: 'currency' }) : null;
const currencyName = (code) => { try { return names?.of(code) || code; } catch { return code; } };
const money = (amount, currency, cents = 2) => `${currency} ${Number(amount).toLocaleString('en', { minimumFractionDigits: cents, maximumFractionDigits: 2 })}`;
// Two names read naturally in the heading; more than that is clearer as codes.
const list = (codes) => new Intl.ListFormat('en', { type: 'conjunction' }).format(codes.length > 2 ? codes : codes.map(currencyName));
const day = (value, options = { day: 'numeric', month: 'short' }) => new Date(`${value}T00:00:00Z`).toLocaleDateString('en-GB', { timeZone: 'UTC', ...options });

function rateDates({ rate_date_from: from, rate_date_to: to }) {
    if (!from) return '';
    if (from === to) return day(to);
    return from.slice(0, 7) === to.slice(0, 7) ? `${day(from, { day: 'numeric' })}–${day(to)}` : `${day(from)} – ${day(to)}`;
}

function rateNumber(value) {
    const digits = value >= 100 ? 2 : 4;
    return Number(value).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: digits });
}

function headline(rates, target) {
    const codes = (basis) => [...new Set(rates.filter((row) => row.basis === basis).map((row) => row.currency))];
    const missing = codes('missing');
    const fallback = codes('fallback');
    if (missing.length) return `${list(missing)} could not be converted.`;
    if (fallback.length) return `${list(fallback)} used a fallback rate.`;
    if (rates.every((row) => row.basis === 'no_conversion')) return `Every payment was already in ${target}.`;
    if (codes('market').length) return codes('official').length ? 'Central bank and market rates were used.' : 'Market rates were used.';
    return codes('manual').length ? 'Some rates were entered by staff.' : 'Every rate came from a central bank.';
}

function exportCsv(rates, target, window) {
    const cell = (value) => `"${String(value ?? '').replaceAll('"', '""')}"`;
    const lines = [['Currency', 'Basis', 'Source', `Average rate per 1 ${target}`, 'Rate date from', 'Rate date to', 'Carried forward (days)', 'Local amount', `Amount in ${target}`, 'Period from', 'Period to (exclusive)'],
        ...rates.map((row) => [row.currency, GROUPS.find((group) => group.basis === row.basis)?.title, row.source_name, row.local_per_unit, row.rate_date_from, row.rate_date_to, row.carried_forward_days, row.local_amount, row.converted_amount, window?.from, window?.to])];
    const url = URL.createObjectURL(new Blob(['﻿' + lines.map((line) => line.map(cell).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a'); link.href = url; link.download = 'exchange-rates.csv'; link.click(); URL.revokeObjectURL(url);
}

function Rate({ row, target }) {
    const carried = row.carried_forward_days;
    return <li className="fx-rate">
        <div className="fx-rate-line">
            <strong>{currencyName(row.currency)} <span className="fx-code">{row.currency}</span></strong>
            {row.basis !== 'no_conversion' && row.local_per_unit && <span className="fx-number"><span className="fx-equals">1 {target} =</span> {rateNumber(row.local_per_unit)}</span>}
        </div>
        <div className="fx-rate-line fx-rate-detail">
            <span>{row.basis === 'no_conversion' ? 'Counted as received' : row.source_name
                ? <>{row.source_name}<span className="fx-dates">{rateDates(row)}{carried > 0 && `, carried forward up to ${carried} ${carried === 1 ? 'day' : 'days'}`}</span></>
                : 'Waiting for a rate'}</span>
            <span className="fx-number">{row.basis !== 'no_conversion' && <>{money(row.local_amount, row.currency, 0)} <span aria-hidden="true">→</span><span className="sr-only"> became </span> </>}<b>{row.converted_amount === null ? '—' : money(row.converted_amount, target)}</b></span>
        </div>
    </li>;
}

/** Shows which exchange rates produced the headline revenue total, and flags any that were not official. */
export default function ExchangeRates({ data }) {
    const dialog = useRef(null);
    const rates = data?.exchange_rates;
    if (!rates?.length) return null;

    const target = data.selected?.normalized_currency || 'USD';
    const groups = GROUPS.map((group) => ({ ...group, rows: rates.filter((row) => row.basis === group.basis) })).filter((group) => group.rows.length);
    const count = (basis) => new Set(rates.filter((row) => row.basis === basis).map((row) => row.currency)).size;
    const alert = count('missing') ? `${count('missing')} missing` : count('fallback') ? `${count('fallback')} fallback` : null;
    const shares = groups.map((group) => ({ ...group, amount: group.rows.reduce((sum, row) => sum + (row.converted_amount || 0), 0) })).filter((group) => group.amount > 0);

    return <>
        <button type="button" className="fx-open" aria-haspopup="dialog" onClick={() => dialog.current.showModal()}>
            <span>Exchange rates</span>
            {alert && <span className={`fx-alert ${count('missing') ? 'fx-alert-missing' : ''}`}>{alert}</span>}
        </button>
        <dialog ref={dialog} className="fx-panel" aria-labelledby="fx-title" onClick={(event) => event.target === dialog.current && dialog.current.close()}>
            <div className="fx-body">
                <header className="fx-header">
                    <div>
                        <p className="fx-period">Exchange rates · {cashWindow(data.window)}</p>
                        <h2 id="fx-title">{headline(rates, target)}</h2>
                    </div>
                    <button type="button" className="fx-close" aria-label="Close exchange rates" onClick={() => dialog.current.close()}><svg viewBox="0 0 16 16" aria-hidden="true"><path d="m4 4 8 8m0-8-8 8" /></svg></button>
                </header>
                {shares.length > 1 && <div className="fx-shares">
                    <div className="fx-bar" aria-hidden="true">{shares.map((group) => <span key={group.basis} className={`fx-fill-${group.basis}`} style={{ flexGrow: group.amount }} />)}</div>
                    <ul>{shares.map((group) => <li key={group.basis}><i className={`fx-fill-${group.basis}`} aria-hidden="true" />{group.title} <b>{money(group.amount, target)}</b></li>)}</ul>
                </div>}
                {groups.map((group) => <section key={group.basis} className="fx-group" aria-labelledby={`fx-${group.basis}`}>
                    <h3 id={`fx-${group.basis}`}>{group.title}</h3>
                    {group.note && <p>{group.note}</p>}
                    <ul>{group.rows.map((row) => <Rate key={`${row.currency}-${row.source_name}`} row={row} target={target} />)}</ul>
                </section>)}
                {data.selected?.normalized_total != null && <p className="fx-total"><span>Collected revenue</span><b>{money(data.selected.normalized_total, target)}</b></p>}
                <footer className="fx-footer">
                    <p>Rates are averages for the period, weighted by payment. They show what payments were worth, not the cash that reached the company.</p>
                    <button type="button" onClick={() => exportCsv(rates, target, data.window)}>Export CSV</button>
                </footer>
            </div>
        </dialog>
    </>;
}
