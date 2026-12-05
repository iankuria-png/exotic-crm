import React from 'react';

function timestamp(value) {
    if (!value) return 'Not recorded';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return 'Not recorded';
    return new Intl.DateTimeFormat('en-GB', {
        day: '2-digit', month: 'short', year: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit',
        timeZone: 'UTC', timeZoneName: 'short',
    }).format(date);
}

function label(value) {
    return value ? String(value).replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase()).replace(/\bCrm\b/g, 'CRM') : 'Not recorded';
}

export default function ActivationResponsibility({ data, confirmationEvidence }) {
    const state = data?.state || 'not_recorded';
    const staff = state === 'staff';
    const automatic = state === 'automatic';
    const actorName = staff ? (data.actor?.name || 'Former CRM user')
        : automatic ? 'Automatic activation'
            : state === 'not_activated' ? 'No activation recorded' : 'Activator not recorded';
    const historicalConfirmation = data?.payment_confirmation;
    const confirmationName = confirmationEvidence?.actor?.name || 'Former CRM user';

    return (
        <section aria-label="Payment and activation responsibility" className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div className="grid gap-px bg-slate-200 sm:grid-cols-2">
                <div className="min-w-0 bg-slate-50 p-4">
                    <h4 className="text-xs font-semibold text-slate-600">Payment confirmation</h4>
                    <p className="mt-2 break-words text-base font-semibold leading-snug text-slate-900">
                        {confirmationEvidence ? confirmationName : 'No verified confirmer'}
                    </p>
                    {confirmationEvidence ? (
                        <div className="mt-1 space-y-1 text-xs leading-5">
                            <time className="block text-slate-700" dateTime={confirmationEvidence.confirmed_at}>
                                {timestamp(confirmationEvidence.confirmed_at)}
                            </time>
                            <p className="font-medium text-teal-800">CRM user #{confirmationEvidence.actor.id}</p>
                        </div>
                    ) : (
                        <div className="mt-1 space-y-1 text-xs leading-5 text-slate-600">
                            <p>Eligible payments stay unassigned in EWMS for review.</p>
                            {historicalConfirmation && (
                                <p className="break-words"><span className="font-medium">Historical entry</span> · <span>{historicalConfirmation.actor?.name || 'Former CRM user'}</span>
                                    {historicalConfirmation.confirmed_at && <time className="block" dateTime={historicalConfirmation.confirmed_at}>{timestamp(historicalConfirmation.confirmed_at)}</time>}
                                </p>
                            )}
                        </div>
                    )}
                </div>
                <div className="min-w-0 bg-white p-4">
                    <h4 className="text-xs font-semibold text-slate-600">Subscription activation</h4>
                    <p className="mt-2 break-words text-base font-semibold leading-snug text-slate-900">{actorName}</p>
                    {staff && data.actor?.role && <p className="mt-1 text-xs leading-5 text-slate-600">{label(data.actor.role)} · CRM user #{data.actor.id}</p>}
                    {data?.activated_at && <time className="mt-1 block text-xs leading-5 text-slate-700" dateTime={data.activated_at}>{timestamp(data.activated_at)}</time>}
                    {!staff && !automatic && state !== 'not_activated' && (
                        <p className="mt-1 text-xs leading-5 text-slate-600">The activation history has no identifiable staff member.</p>
                    )}
                </div>
            </div>
            <div className="border-t border-slate-200 p-4">
                <dl className="grid gap-x-6 gap-y-3 text-xs sm:grid-cols-3">
                    <div><dt className="text-slate-500">Payment method</dt><dd className="mt-1 font-medium text-slate-800">{label(data?.method)}</dd></div>
                    <div><dt className="text-slate-500">Activation source</dt><dd className="mt-1 break-words font-medium text-slate-800">{label(data?.source)}</dd></div>
                    <div><dt className="text-slate-500">Activation evidence</dt><dd className="mt-1 font-medium text-slate-800">{data?.evidence || 'Not recorded'}</dd></div>
                </dl>
                {data?.reason ? <p className="mt-3 break-words rounded-lg bg-slate-50 px-3 py-2 text-xs leading-5 text-slate-600"><span className="font-semibold text-slate-800">Reason</span> · {data.reason}</p> : null}
                {data?.recorded_at ? <p className="mt-3 text-[11px] text-slate-500">Recorded {timestamp(data.recorded_at)}</p> : null}
            </div>
        </section>
    );
}
