import { Link, useForm, usePage } from '@inertiajs/react';
import AccountLayout, { Field, Submit } from '../../Components/AccountLayout';
import { useTranslation } from '../../hooks/useTranslation';

export default function Login() {
    const { accountRoutes } = usePage().props;
    const { t } = useTranslation();
    const form = useForm({ email: '', password: '' });
    form.dontRemember('password');
    function submit(event) { event.preventDefault(); form.post(accountRoutes.login, { onFinish: () => form.reset('password') }); }
    return <AccountLayout title="authui.login"><form onSubmit={submit} className="space-y-5">
        <Field name="email" label="authui.email" type="email" required maxLength={254} autoComplete="username" value={form.data.email} onChange={e => form.setData('email', e.target.value)} error={form.errors.email} />
        <Field name="password" label="authui.password" type="password" required maxLength={512} autoComplete="current-password" value={form.data.password} onChange={e => form.setData('password', e.target.value)} error={form.errors.password} />
        <Submit processing={form.processing} label="authui.login" />
        <Link href={accountRoutes.forgot} className="inline-block text-sm text-emerald-800 underline">{t('authui.forgot')}</Link>
    </form></AccountLayout>;
}
