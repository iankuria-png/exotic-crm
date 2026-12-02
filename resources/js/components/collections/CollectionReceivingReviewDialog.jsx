import React, { useEffect, useRef, useState } from 'react';
import api from '../../services/api';
import { eat, Icon, primaryButton, secondaryButton } from './collectionUi';
import { receivingCopy, receivingError } from './receivingCopy';

export default function CollectionReceivingReviewDialog({ incident, deviceLabel, onClose, onRecovered }) {
    const dialog = useRef(null);
    const requestKey = useRef(crypto.randomUUID());
    const requestSequence = useRef(0);
    const [mode, setMode] = useState(incident.reason === 'payment_filter_format_drift' && incident.last_signal_active !== false ? 'manual_24h' : 'resume');
    const [preview, setPreview] = useState(null);
    const [checking, setChecking] = useState(false);
    const [saving, setSaving] = useState(false);
    const [note, setNote] = useState('');
    const [error, setError] = useState('');
    const [result, setResult] = useState(null);
    useEffect(() => {
        const before = document.activeElement;
        dialog.current.showModal();
        return () => { requestSequence.current++; if (before?.isConnected) before.focus(); else document.querySelector('[aria-label="Receiving phone health"] button')?.focus(); };
    }, []);
    async function check(selectedMode = mode) {
        const sequence = ++requestSequence.current;
        setChecking(true); setError(''); setPreview(null);
        try {
            const response = await api.post(`/crm/collections/receiving-incidents/${incident.id}/recovery-preview`, { expected_revision: incident.revision, mode: selectedMode });
            if (sequence === requestSequence.current) setPreview(response.data);
        } catch (e) {
            if (sequence === requestSequence.current) setError(receivingError(e.response?.data?.reason));
        } finally { if (sequence === requestSequence.current) setChecking(false); }
    }
    useEffect(() => { check(mode); }, [mode, incident.id, incident.revision]);
    async function confirm(event) {
        event.preventDefault();
        if (!preview?.eligible || note.trim().length < 5 || saving) return;
        setSaving(true); setError('');
        try {
            const response = await api.post(`/crm/collections/receiving-incidents/${incident.id}/recover`, {
                expected_revision: preview.expected_revision, expected_revision_set: preview.expected_revision_set,
                mode, note: note.trim(), idempotency_key: requestKey.current,
            });
            setResult(response.data); onRecovered();
        } catch (e) {
            setError(receivingError(e.response?.data?.reason));
            if (e.response?.status === 409 || e.response?.status === 422) setPreview(null);
        } finally { setSaving(false); }
    }
    const close = () => { if (!saving) onClose(); };
    return <dialog ref={dialog} aria-labelledby="receiving-review-title" aria-describedby="receiving-review-description"
        onCancel={event => { event.preventDefault(); close(); }} onClick={event => { if (event.target === event.currentTarget) close(); }}
        className="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-950/35">
        <div className="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div><p className="mb-1 text-xs text-slate-500">{deviceLabel}</p><h2 id="receiving-review-title" className="text-lg font-semibold">{result ? 'Recovery recorded' : 'Review receiving account'}</h2></div>
            <button type="button" onClick={close} disabled={saving} aria-label="Close receiving review" className={`${secondaryButton} !p-2.5`}><Icon name="close" /></button>
        </div>
        <div className="space-y-4 p-5">
            <p id="receiving-review-description" className="text-sm text-slate-600">{receivingCopy[incident.reason]?.body || receivingCopy.account_review.body}</p>
            {result ? <>
                <div role="status" className="rounded-lg border border-teal-200 bg-teal-50 p-4 text-sm text-teal-950">
                    <p className="font-semibold">{result.result === 'manual_available' ? `Staff processing available until ${eat(result.manual_until)}` : 'Receiving suspension resolved'}</p>
                    <p className="mt-2">Automatic activation stays paused. No receipts were activated or retried by this recovery.</p>
                </div>
                <button type="button" onClick={close} className={primaryButton}>Done</button>
            </> : <>
                {incident.reason === 'payment_filter_format_drift' && <fieldset className="space-y-2"><legend className="mb-2 text-sm font-medium">Recovery option</legend>
                    {[['manual_24h', 'Continue manually for 24 hours'], ['resume', 'Recheck and resume after the phone alert clears']].map(([value, label]) => <label key={value} className="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-200 p-3 text-sm"><input className="mt-0.5 accent-teal-700" type="radio" name="receiving-mode" checked={mode === value} disabled={saving} onChange={() => { requestKey.current = crypto.randomUUID(); setMode(value); }} />{label}</label>)}
                </fieldset>}
                <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <div className="flex items-center justify-between gap-3"><h3 className="text-sm font-medium">Current checks</h3><button type="button" disabled={checking || saving} onClick={() => { requestKey.current = crypto.randomUUID(); check(); }} className="rounded px-2 py-1.5 text-sm font-medium text-teal-800 focus-visible:ring-2 focus-visible:ring-teal-600">{checking ? 'Checking…' : 'Check again'}</button></div>
                    {checking && <p role="status" className="mt-2 text-sm text-slate-500">Checking current phone and account evidence…</p>}
                    {preview && <ul className="mt-2 space-y-2">{preview.checks.map((c, i) => <li key={`${c.key}-${i}`} className={`flex items-start gap-2 text-sm ${c.ok ? 'text-teal-900' : 'text-amber-950'}`}><span aria-hidden="true">{c.ok ? '✓' : '!'}</span><span>{c.label}{!c.ok && <span className="mt-1 block text-xs">{receivingError(c.key)}</span>}</span></li>)}</ul>}
                </div>
                {mode === 'manual_24h' && <p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm leading-relaxed text-amber-950">The phone alert stays unresolved. This older app may discard unfamiliar messages, and CRM cannot distinguish another phone-only alert while its flag stays on. Only newly confirmed staff operations on validated receipts can proceed. Automatic activation remains paused.</p>}
                {preview?.effects?.length > 0 && <ul className="list-disc space-y-1 pl-5 text-sm text-slate-600">{preview.effects.map(effect => <li key={effect}>{effect}</li>)}</ul>}
                <form onSubmit={confirm} className="space-y-3">
                    <div><label htmlFor="receiving-review-note" className="block text-sm font-medium">Review note</label><textarea id="receiving-review-note" rows={3} value={note} onChange={e => setNote(e.target.value)} disabled={saving} required minLength={5} maxLength={500} aria-describedby="receiving-note-help" className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600" /><p id="receiving-note-help" className="mt-1 text-xs text-slate-500">Record what you checked. This approval is saved with your name and time.</p></div>
                    {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
                    <div className="flex flex-wrap gap-2"><button type="submit" disabled={checking || saving || !preview?.eligible || note.trim().length < 5} className={primaryButton}>{saving ? 'Recording recovery…' : mode === 'manual_24h' ? 'Approve manual continuation' : 'Confirm recovery'}</button><button type="button" onClick={close} disabled={saving} className={secondaryButton}>Cancel</button></div>
                </form>
            </>}
        </div>
    </dialog>;
}
