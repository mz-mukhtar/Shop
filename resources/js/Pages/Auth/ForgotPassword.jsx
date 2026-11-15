import { Link, useForm, usePage } from '@inertiajs/react';
import AccountLayout, { Field, Submit } from '../../Components/AccountLayout';
import { useTranslation } from '../../hooks/useTranslation';

export default function ForgotPassword() {
    const { accountRoutes } = usePage().props;
    const { t } = useTranslation();
    const form = useForm({ email: '' });
    return <AccountLayout title="authui.forgot"><p className="mb-5 text-sm leading-relaxed text-stone-600">{t('authui.recovery_intro')}</p><form className="space-y-5" onSubmit={e => { e.preventDefault(); form.post(accountRoutes.forgot); }}>
        <Field name="email" label="authui.email" type="email" required maxLength={254} autoComplete="email" value={form.data.email} onChange={e => form.setData('email', e.target.value)} error={form.errors.email} />
        <Submit processing={form.processing} label="authui.send_link" />
        <Link href={accountRoutes.login} className="inline-block text-sm text-emerald-800 underline">{t('authui.login')}</Link>
    </form></AccountLayout>;
}
