import { Link, useForm, usePage } from '@inertiajs/react';
import AccountLayout, { Field, Submit } from '../../Components/AccountLayout';
import { useTranslation } from '../../hooks/useTranslation';

export default function VerifyEmail() {
    const { account, accountRoutes } = usePage().props;
    const { t } = useTranslation();
    const form = useForm({ code: '' });
    const send = useForm({});
    form.dontRemember('code');
    return <AccountLayout title="authui.verify"><p className="mb-5 break-words text-sm text-stone-600">{t('authui.verify_intro')} <strong>{account.email}</strong></p>
        <form className="mb-6" onSubmit={e => { e.preventDefault(); send.post(accountRoutes.sendCode); }}><Submit processing={send.processing} label="authui.send_code" />{send.errors.code && <p role="alert" className="mt-2 text-sm text-red-700">{t(send.errors.code)}</p>}</form>
        <form className="space-y-5" onSubmit={e => { e.preventDefault(); form.post(accountRoutes.verifyCode, { onFinish: () => form.reset('code') }); }}>
            <Field name="code" label="authui.code" required inputMode="numeric" pattern="[0-9]{6}" minLength={6} maxLength={6} autoComplete="one-time-code" value={form.data.code} onChange={e => form.setData('code', e.target.value)} error={form.errors.code} />
            <Submit processing={form.processing} label="authui.verify" />
        </form><Link href={accountRoutes.logout} method="post" as="button" className="mt-6 text-sm text-emerald-800 underline">{t('authui.logout')}</Link>
    </AccountLayout>;
}
