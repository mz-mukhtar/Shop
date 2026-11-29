import { Link, usePage } from '@inertiajs/react';
import AccountLayout from '../../Components/AccountLayout';
import { buttonClass } from '../../Components/Catalog';
import { useTranslation } from '../../hooks/useTranslation';

export default function Account({ accessStatus, shopUrl, role }) {
    const { account, navigation } = usePage().props;
    const { t } = useTranslation();
    const platform = navigation.some(link => link.label === 'adminui.platform');
    const notices = {
        pending: 'adminui.pending_notice', suspended: 'adminui.suspended_notice',
        unassigned: 'owner.unassigned', plan_blocked: 'owner.plan_blocked',
        expired: shopUrl ? 'owner.read_only' : 'owner.plan_blocked', active: shopUrl ? null : 'owner.denied',
    };
    return <AccountLayout title="authui.account">
        <p className="break-words font-semibold">{account.name}</p>
        <p className="mt-1 break-words text-sm text-stone-600">{account.email}</p><p className="text-sm">{t(platform ? 'work.platform_role' : 'adminui.role_'+role)}</p>
        {!platform && notices[accessStatus] && <p className="mt-5 rounded-lg bg-stone-100 p-4">{t(notices[accessStatus])}</p>}
        {shopUrl && <Link href={shopUrl} className={`${buttonClass} mt-6 w-full`}>{t('owner.open')}</Link>}
    </AccountLayout>;
}
