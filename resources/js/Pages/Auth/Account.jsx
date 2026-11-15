import { Link, usePage } from '@inertiajs/react';
import AccountLayout from '../../Components/AccountLayout';
import { useTranslation } from '../../hooks/useTranslation';

export default function Account({ accessStatus }) {
    const { account, accountRoutes } = usePage().props;
    const { t } = useTranslation();
    return <AccountLayout title="authui.account"><p className="break-words font-medium">{account.name}</p><p className="mt-2 break-words text-sm text-stone-600">{account.email}</p><p className="mt-5 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">{t('authui.verified')}</p><p className="mt-5 text-sm leading-relaxed text-stone-600">{t(accessStatus === 'pending' ? 'adminui.pending_notice' : accessStatus === 'suspended' ? 'adminui.suspended_notice' : 'adminui.account_intro')}</p><Link href={accountRoutes.logout} method="post" as="button" className="mt-6 rounded-lg border border-stone-300 px-4 py-2 text-sm">{t('authui.logout')}</Link></AccountLayout>;
}
