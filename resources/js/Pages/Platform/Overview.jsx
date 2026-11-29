import { Link } from '@inertiajs/react';
import AccountLayout from '../../Components/AccountLayout';
import { useTranslation } from '../../hooks/useTranslation';

export default function Overview({ counts }) {
    const { t } = useTranslation();
    const href = key => '/platform/shops' + (key === 'total' ? '' : ['active','pending','suspended'].includes(key) ? '?status='+key : '?readiness='+key);
    return <AccountLayout title="work.overview" wide>
        <Link href="/platform/shops/create" className="market-action bg-emerald-950 text-white">{t('adminui.create_shop')}</Link>
        <div className="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-4">{Object.entries(counts).map(([key,n]) =>
            <Link key={key} className="task-tile" href={href(key)}><strong className="block text-3xl">{n}</strong>{t((['active','pending','suspended'].includes(key)?'adminui.':'work.')+key)}</Link>)}</div>
        <p className="mt-4 text-sm text-stone-600">{t('work.overlap')}</p>
    </AccountLayout>;
}
