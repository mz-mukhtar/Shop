import { useForm, usePage } from '@inertiajs/react';
import { Field } from './AccountLayout';
import { useTranslation } from '../hooks/useTranslation';

export function useAdminForm(data) {
    const form = useForm({ ...data, current_password: '' });
    form.dontRemember('current_password');
    return form;
}
export function Password({ form }) {
    const { t } = useTranslation();
    const path = usePage().url;
    const platform = path.startsWith('/platform');
    return <div><Field name="current_password" label={platform ? "work.password" : "adminui.current_password"} type="password" required autoComplete="current-password" value={form.data.current_password} onChange={e => form.setData('current_password', e.target.value)} error={form.errors.current_password} />{path.startsWith('/platform/shops/create') && <p className="mt-1 text-sm">{t('work.confirm_help')}</p>}</div>;
}
export function Errors({ form }) {
    const { t } = useTranslation();
    const errors = Object.values(form.errors).flat();
    return errors.length > 0 && <div role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-800">{errors.map((error, index) => <p key={index}>{t(typeof error === 'string' && (error.startsWith('adminui.') || error.startsWith('authui.')) ? error : 'adminui.invalid_input')}</p>)}</div>;
}
export function PlanReadiness({ plans }) {
    const { t } = useTranslation();
    const missing = ['Basic','Standard','Business'].filter(name => !plans.some(plan => plan.name === name));
    return missing.length > 0 && <p role="status" className="mb-4 rounded-lg bg-amber-50 p-3">{t('work.plan_setup',{tiers:missing.join(', ')})}</p>;
}
export function PlanFields({ form, plans }) {
    const { timeZone } = usePage().props;
    const { t } = useTranslation();
    const selected = plans.find(plan => String(plan.id) === String(form.data.plan_id));
    return <><label className="block text-sm font-medium">{t('adminui.plan')}<select name="plan_id" required value={form.data.plan_id} onChange={e => form.setData('plan_id', e.target.value)} className="mt-2 block w-full rounded-lg border border-stone-300 p-3"><option value="">{t('adminui.select_plan')}</option>{plans.map(plan => <option key={plan.id} value={plan.id}>{plan.name} · {plan.max_users} {t('adminui.staff_slots')}</option>)}</select></label>{selected && <p role="note">{t(selected.receiving ? 'adminui.receiving_yes' : 'adminui.receiving_no')} {t(selected.sales ? 'adminui.sales_yes' : 'adminui.sales_no')}</p>}<Field name="ends_at"  label="adminui.ends_at" type="datetime-local" value={form.data.ends_at ?? ''} onChange={e => form.setData('ends_at', e.target.value)} error={form.errors.ends_at} /><p className="text-xs text-stone-500">{timeZone}</p></>;
}
export function InvitationActions({ url, canResend = true, canCancel = true }) {
    const { t } = useTranslation();
    const form = useAdminForm({ action: 'resend' });
    function submit(event) { event.preventDefault(); const action = event.nativeEvent.submitter?.value ?? 'resend'; form.transform(data => ({ ...data, action })); form.post(url, { preserveScroll: true, onFinish: () => form.reset('current_password') }); }
    return <form onSubmit={submit} className="mt-4 space-y-4"><Errors form={form} /><Password form={form} /><div className="flex flex-wrap gap-3"><button name="action" value="resend" disabled={form.processing || !canResend} className="rounded-lg border border-stone-300 px-4 py-2 text-sm">{t('adminui.resend')}</button><button name="action" value="cancel" disabled={form.processing || !canCancel} className="rounded-lg border border-red-200 px-4 py-2 text-sm text-red-800">{t('adminui.cancel')}</button></div></form>;
}
