import { Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { takeRecoveryLink } from '../../recoveryLink';
import AccountLayout, { Field, Submit } from '../../Components/AccountLayout';
import { useTranslation } from '../../hooks/useTranslation';

export default function ResetPassword({ invitation = false }) {
    const { accountRoutes } = usePage().props;
    const { t } = useTranslation();
    const [credential] = useState(takeRecoveryLink);
    const form = useForm({ ...credential, password: '', password_confirmation: '' });
    form.dontRemember('email', 'token', 'password', 'password_confirmation');
    return <AccountLayout title={invitation ? "adminui.accept_invitation" : "authui.reset"}><p className="mb-5 text-sm text-stone-600">{t('authui.password_rules')}</p><form className="space-y-5" onSubmit={e => { e.preventDefault(); form.post(invitation ? accountRoutes.invitation : accountRoutes.reset, { onFinish: () => form.reset('password', 'password_confirmation') }); }}>
        <Field name="email" label="authui.email" type="email" required maxLength={254} autoComplete="email" value={form.data.email} onChange={e => form.setData('email', e.target.value)} error={form.errors.email} />
        <Field name="password" label="authui.new_password" type="password" required minLength={12} maxLength={128} autoComplete="new-password" value={form.data.password} onChange={e => form.setData('password', e.target.value)} error={form.errors.password} />
        <Field name="password_confirmation" label="authui.confirm_password" type="password" required minLength={12} maxLength={128} autoComplete="new-password" value={form.data.password_confirmation} onChange={e => form.setData('password_confirmation', e.target.value)} error={form.errors.password_confirmation} />
        {(form.errors.token || !form.data.token) && <p role="alert" className="text-sm text-red-700">{t(invitation ? 'adminui.invalid_invitation' : 'authui.invalid_link')}</p>}
        <Submit processing={form.processing || !form.data.token} label={invitation ? "adminui.accept_invitation" : "authui.reset"} />
        <Link href={accountRoutes.forgot} className="inline-block text-sm text-emerald-800 underline">{t('authui.forgot')}</Link>
    </form></AccountLayout>;
}
