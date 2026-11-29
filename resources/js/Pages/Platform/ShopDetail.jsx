import AccountLayout, { Submit } from '../../Components/AccountLayout';
import { Errors, Password, PlanFields, InvitationActions, useAdminForm } from '../../Components/Administration';
import { useTranslation } from '../../hooks/useTranslation';

export default function ShopDetail({ shop, owners, invitation, readiness, events, plans, actions }) {
    const { t } = useTranslation();
    const planName = id => plans.find(plan => plan.id === id)?.name ?? String(id ?? '—');
    const eventDetails = event => { try { return JSON.parse(event.details) ?? {}; } catch { return {}; } };
    const status = useAdminForm({ status: 'active' });
    const plan = useAdminForm({ plan_id: shop.plan_id ?? '', ends_at: shop.assignment_ends_at?.slice(0,16) ?? '' });
    const ready = readiness.plan && readiness.owner;
    const inviteState = invitation ? (invitation.expired ? 'expired' : invitation.status) : 'no_invitation';
    const blocker = !readiness.plan ? 'adminui.plan_required' : !readiness.owner ? 'adminui.owner_required' : null;
    return <AccountLayout title="adminui.shop_details" wide>
        <h2 className="wrap-anywhere text-2xl font-semibold">{shop.name}</h2>
        <section className="my-4 rounded-xl border border-[#d1dfcf] bg-[#e9f0e4] p-4">
            <h3 className="font-semibold">{t('adminui.readiness')}</h3>
            <dl className="mt-3 grid gap-3 sm:grid-cols-2">
                {[
                    ['adminui.plan', readiness.expired ? t('adminui.expired_plan') : readiness.plan ? planName(shop.plan_id) : t('adminui.plan_required')],
                    ['adminui.invitation', t('adminui.'+inviteState)],
                    ['adminui.owner', t(readiness.owner ? 'adminui.owner_verified' : 'adminui.awaiting_owner')],
                    ['adminui.shop_status', t('adminui.'+shop.status)],
                ].map(([label,value]) => <div key={label}><dt className="text-sm text-stone-600">{t(label)}</dt><dd className="font-semibold">{value}</dd></div>)}
            </dl>
            {shop.status !== 'active' && <p className="mt-3 border-t border-stone-300 pt-3">{t(blocker ?? 'adminui.ready_activate')}</p>}
        </section>
        <div className="grid gap-7 md:grid-cols-2">
            <section><h3 className="font-semibold">{t('adminui.owner')}</h3>
                {owners.map(owner => <div key={owner.email} className="mt-2 wrap-anywhere text-sm"><p>{owner.name} · {owner.email}</p>
                    <p>{t(owner.active ? 'adminui.enabled' : 'adminui.disabled')} · {t(owner.verified ? 'adminui.verified' : 'adminui.unverified')}</p></div>)}
                {invitation?.status === 'pending' && <p className="mt-2 text-sm">{t('adminui.delivery')} · {t('adminui.'+(invitation.delivery ?? 'no_attempt'))}</p>}
                {(invitation?.can_resend || invitation?.can_cancel) && <InvitationActions url={actions.invitation} canResend={invitation.can_resend} canCancel={invitation.can_cancel}/>}
            </section>
            <section><h3 className="mb-2 font-semibold">{t('adminui.shop_status')}</h3>
                <p className="mb-3 text-sm">{t(shop.status === 'suspended' ? 'adminui.activation_effect' : 'adminui.suspension_effect')}</p>
                <form className="space-y-4" onSubmit={e => {
                    e.preventDefault();
                    const value = e.nativeEvent.submitter.value;
                    status.transform(data => ({ ...data, status: value }));
                    status.post(actions.status, { onFinish: () => status.reset('current_password') });
                }}><Errors form={status}/><Password form={status}/>
                    <div className="flex flex-wrap gap-2">
                        {shop.status !== 'active' && <button name="status" value="active" disabled={status.processing || !ready} className="market-action bg-emerald-950 text-white disabled:opacity-50">{t('adminui.activate')}</button>}
                        {shop.status !== 'suspended' && <button name="status" value="suspended" disabled={status.processing} className="market-action border border-red-300 text-red-800">{t('adminui.suspend')}</button>}
                    </div>
                </form>
            </section>
            <section><h3 className="mb-4 font-semibold">{t('adminui.plan')}</h3>
                <form className="space-y-4" onSubmit={e => { e.preventDefault(); plan.post(actions.plan, { onFinish: () => plan.reset('current_password') }); }}>
                    <Errors form={plan}/><PlanFields form={plan} plans={plans}/><Password form={plan}/><Submit processing={plan.processing} label="adminui.assign_plan"/>
                </form>
            </section>
            <section><h3 className="mb-4 font-semibold">{t('adminui.history')}</h3><ol className="space-y-3 text-sm">{events.map((event, i) => { const details = eventDetails(event); return <li key={i} className="rounded-lg bg-stone-50 p-3"><p>{t(`adminui.event_${event.event.replaceAll('.', '_')}`)}</p><p className="mt-1 text-xs text-stone-600">{t('adminui.by_account', { id: event.actor_id ?? '—' })}{event.subject_user_id ? ` · ${t('adminui.subject_account', { id: event.subject_user_id })}` : ''}</p>{event.event === 'plan.assigned' && details.after && <p className="mt-1 text-xs">{t('adminui.plan_change', { before: planName(details.before?.plan_id), after: planName(details.after.plan_id) })}</p>}{event.event === 'shop.status' && <p className="mt-1 text-xs">{t(`adminui.${details.before}`)} → {t(`adminui.${details.after}`)}</p>}{event.event === 'staff.updated' && details.after && <p className="mt-1 text-xs">{t(`adminui.role_${details.after.role}`)} · {t(details.after.is_active ? 'adminui.enabled' : 'adminui.disabled')}</p>}<time className="text-xs text-stone-500">{event.created_at}</time></li>; })}</ol></section></div></AccountLayout>;
}
