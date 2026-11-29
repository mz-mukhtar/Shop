import { Link } from '@inertiajs/react';
import AccountLayout from '../../Components/AccountLayout';
import { useTranslation } from '../../hooks/useTranslation';

export default function Shops({ shops }) {
    const { t } = useTranslation();
    return <AccountLayout title="adminui.platform" wide><Link href="/platform/shops/create" className="inline-block rounded-lg bg-emerald-900 px-4 py-3 text-sm font-semibold text-white">{t('adminui.create_shop')}</Link><ul className="mt-6 divide-y divide-stone-200">{shops.data.map(shop => <li key={shop.id} className="flex flex-wrap items-center justify-between gap-3 py-4"><Link href={shop.url} className="min-w-0 max-w-full wrap-anywhere font-medium text-emerald-900 underline">{shop.name}</Link><span className="text-sm">{t(`adminui.${shop.status}`)}</span></li>)}</ul>{!shops.data.length && <p className="mt-6 text-stone-600">{t('adminui.empty')}</p>}<nav className="mt-5 flex justify-between text-sm">{shops.prev_page_url && <Link href={shops.prev_page_url}>{t('home.previous')}</Link>}{shops.next_page_url && <Link href={shops.next_page_url}>{t('home.next')}</Link>}</nav></AccountLayout>;
}
