import React, { useEffect, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import api from '../../services/api';
import { useAuth } from '../../hooks/useAuth';
import { eat, Icon, primaryButton, secondaryButton, quietButton } from './collectionUi';
import CollectionReceivingReviewDialog from './CollectionReceivingReviewDialog';
import { receivingCopy, receivingError } from './receivingCopy';

const localRead = key => { try { return localStorage.getItem(key) === 'hidden'; } catch { return false; } };
const localWrite = key => { try { localStorage.setItem(key, 'hidden'); } catch { /* Dismissal still works for this view. */ } };
const when = value => value ? eat(value) : 'No signed contact yet';

export default function CollectionDeviceHealthPanel({ platformId }) {
    const { user } = useAuth();
    const client = useQueryClient();
    const [hidden, setHidden] = useState(new Set());
    const [revealed, setRevealed] = useState(new Set());
    const [review, setReview] = useState(null);
    const [busy, setBusy] = useState('');
    const [error, setError] = useState('');
    const queryKey = ['collection-device-health', user?.id, platformId || null];
    const query = useQuery({ queryKey, queryFn: async () => (await api.get('/crm/collections/device-health', { params: { platform_id: platformId || undefined } })).data,
        refetchInterval: () => document.visibilityState === 'visible' ? 10000 : false, refetchOnWindowFocus: true });
    useEffect(() => { setHidden(new Set()); setBusy(''); setRevealed(new Set()); setReview(null); setError(''); }, [platformId, user?.id]);
    useEffect(() => {
        for (const device of query.data?.devices || []) {
            if (!device.capture_ready || !device.id) continue;
            try { const prefix = `receiving-notice:${user?.id}:${device.id}:`; for (const key of Object.keys(localStorage)) if (key.startsWith(prefix)) localStorage.removeItem(key); } catch { /* Storage can be unavailable. */ }
        }
    }, [query.data, user?.id]);
    const invalidate = () => {
        client.invalidateQueries({ queryKey: ['collection-device-health'] });
        client.invalidateQueries({ queryKey: ['collection-arrivals'] });
        client.invalidateQueries({ queryKey: ['collection-receipts'] });
        client.invalidateQueries({ queryKey: ['collection-account-policies'] });
    };
    async function hide(device, incident, key) {
        setBusy(key); setError('');
        try {
            if (incident) {
                await api.post(`/crm/collections/receiving-incidents/${incident.id}/dismiss`, {
                    expected_revision: incident.revision, expected_notice_key: incident.notice_key, health_state: incident.health_state,
                });
            } else localWrite(key);
            setHidden(previous => new Set(previous).add(incident ? `${user?.id}:${key}` : key));
            setRevealed(previous => { const next = new Set(previous); next.delete(device.id); return next; });
            if (incident) query.refetch();
        } catch (e) { setError(receivingError(e.response?.data?.reason)); query.refetch(); }
        finally { setBusy(''); }
    }
    return <section aria-label="Receiving phone health" className="mb-5 border-b border-slate-200 pb-4">
        <div className="mb-2 flex items-center justify-between gap-3"><h3 className="text-sm font-semibold text-slate-900">Receiving status</h3>
            <button type="button" disabled={query.isFetching} onClick={() => query.refetch()} className={quietButton}>{query.isFetching ? 'Checking…' : 'Check again'}</button></div>
        {query.isError && <p role="alert" className="mb-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">Status could not refresh. The last loaded details may be out of date. Check your connection and try again.</p>}
        {query.isPending && <p role="status" className="py-2 text-sm text-slate-500">Checking the receiving phone…</p>}
        {!query.isPending && query.data?.devices?.length === 0 && <p className="text-sm text-slate-600">No receiving phone is enrolled in this market. An administrator can review setup.</p>}
        {query.data?.devices?.map((device, index) => {
            const code = device.diagnosis || device.state;
            const copy = receivingCopy[code] || receivingCopy.account_review;
            const incidents = device.incidents || [];
            // Health-only/legacy fallback keys are personal and stable during the same condition.
            const fallbackKey = `receiving-notice:${user?.id}:${device.id || index}:${code}:${device.state === 'no_recent_contact' ? device.last_check_in_at || '' : ''}`;
            const open = revealed.has(device.id);
            const connected = device.connection_state === 'connected';
            const metadata = <span className="text-xs text-slate-500">{device.label} · {connected ? 'Phone connected' : 'Connection needs checking'} · {when(device.last_contact_at)}</span>;
            if (device.source === 'kopokopo') return <div key={device.id || index} className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm"><p className="font-medium text-slate-800">{device.label} · {device.capture_ready ? 'Reconciliation current' : 'Connection needs checking'}</p><p className="mt-1 text-xs text-slate-500">{device.capture_ready ? 'Direct till reconciliation is current. Each receipt still follows its matching and review checks.' : 'Open Kenya incoming payments to review the KopoKopo connection and reconciliation.'}</p></div>;
            if (device.capture_ready) return <div key={device.id || index} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5"><span className="flex items-center gap-2 text-sm font-medium text-teal-900"><Icon name="check" />Receiving normally</span>{metadata}</div>;
            const notices = incidents.length ? incidents : [null];
            const visible = notices.filter(incident => open || !(incident ? incident.dismissed || hidden.has(`${user?.id}:${incident.notice_key}`) : localRead(fallbackKey) || hidden.has(fallbackKey)));
            if (!visible.length) return <div key={device.id || index} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm"><div><span className="font-medium text-slate-700">{device.manual_processing_available ? 'Staff processing available' : 'Receiving review pending'}</span><span className="ml-2 text-xs text-slate-500">{device.manual_processing_available ? `Until ${when(device.manual_until)}` : 'Processing restrictions remain'}</span></div><button type="button" onClick={() => setRevealed(previous => new Set(previous).add(device.id))} className={quietButton}>Show details</button></div>;
            return <div key={device.id || index} className="space-y-2">{visible.map(incident => {
                const details = receivingCopy[incident?.reason] || copy;
                const key = incident?.notice_key || fallbackKey;
                const canReview = incident?.allowed_actions?.includes('preview_recovery');
                return <div key={incident?.id || 'health'} className="rounded-lg border border-amber-200 border-l-[3px] border-l-amber-400 bg-amber-50/60 px-4 py-3">
                    <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1"><h4 className="text-sm font-semibold text-slate-900">{device.manual_processing_available ? `Staff processing available until ${when(device.manual_until)}` : details.title}</h4>{metadata}</div>
                    <p className="mt-1.5 max-w-4xl text-sm leading-relaxed text-slate-700">{device.manual_processing_available ? 'A manager approved a temporary continuation for validated receipts. Automatic activation remains paused; the phone-format alert is still open.' : details.body}</p>
                    <div className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">
                        {incident?.first_observed_at && <span>First observed {when(incident.first_observed_at)}</span>}
                        {device.last_receipt_at && <span>Last receipt {when(device.last_receipt_at)}</span>}
                        <span>{device.manual_processing_available ? 'New staff confirmations only' : 'Hiding this notice does not change payment checks'}</span>
                    </div>
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        {canReview && <button type="button" onClick={() => setReview({ incident, label: device.label })} className={primaryButton}>{device.manual_processing_available ? 'Review continuation' : 'Review & recover'}</button>}
                        {!canReview && incident && <span className="mr-2 text-xs text-slate-500">A manager can review recovery options.</span>}
                        <button type="button" disabled={busy === key} onClick={() => hide(device, incident, key)} className={quietButton}>{busy === key ? 'Hiding…' : 'Hide notice'}</button>
                    </div>
                </div>;
            })}</div>;
        })}
        {error && <p role="alert" className="mt-2 text-sm text-red-700">{error}</p>}
        {review && <CollectionReceivingReviewDialog incident={query.data?.devices?.flatMap(d => d.incidents || []).find(i => i.id === review.incident.id) || review.incident} deviceLabel={review.label} onClose={() => setReview(null)} onRecovered={invalidate} />}
    </section>;
}
