import { Link } from '@inertiajs/react';
import AccountLayout from '../../Components/AccountLayout';
import { useTranslation } from '../../hooks/useTranslation';

export default function Shops({ shops, filters }) {
    const { t } = useTranslation();
    const path = '/platform/shops';
    const active = filters.q || filters.status || filters.readiness;
    return <AccountLayout title="adminui.platform" wide>
        <form action={path} role="search" className="grid grid-cols-2 items-end gap-2 rounded-xl bg-[#e9f0e4] p-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]">
            <label className="col-span-2 lg:col-span-1">{t('adminui.shop_name')}<input type="search" name="q" defaultValue={filters.q} maxLength={100} className="market-input"/></label>
            {[['status','adminui.shop_status',['active','pending','suspended']],['readiness','adminui.readiness',['owner_verified','awaiting_owner','expired_plan','invited','failed','expiring']]].map(([name,label,values]) =>
                <label className="min-w-0 text-sm" key={name}>{t(label)}<select className="market-input" name={name} defaultValue={filters[name] ?? ''}>
                    <option value="">{t('adminui.all')}</option>{values.map(value => <option key={value} value={value}>{t((['invited','failed','expiring'].includes(value)?'work.':'adminui.')+value)}</option>)}
                </select></label>)}
            <button className="market-action col-span-2 bg-emerald-950 text-white lg:col-span-1">{t('directory.find')}</button>
        </form>
        <div className="my-4 flex flex-wrap items-center justify-between gap-3">
            <Link href={path+'/create'} className="market-action border border-emerald-900 text-emerald-950">{t('adminui.create_shop')}</Link>
            {active && <Link href={path} className="market-action underline">{t('directory.clear')}</Link>}
        </div>
        <ul className="divide-y divide-stone-200 border-y border-stone-200">{shops.data.map(shop => <li key={shop.id} className="grid min-w-0 gap-x-4 gap-y-1 py-3 md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)] md:items-center">
            <Link href={shop.url} className="inline-flex min-h-11 items-center wrap-anywhere font-semibold text-emerald-950 underline underline-offset-4">{shop.name}</Link>
            <span className="w-fit rounded-md bg-[#e9f0e4] px-2 py-1 text-sm font-semibold">{t('adminui.'+shop.status)}</span>
            <span className="text-sm">{shop.plan ?? t('adminui.plan_required')}{shop.plan && shop.plan_state !== 'active' && ' · '+t('adminui.'+shop.plan_state)}</span>
            <span className="text-sm">{t(shop.owner_ready ? 'adminui.owner_verified' : 'adminui.awaiting_owner')}</span>
        </li>)}</ul>
        {!shops.data.length && <p className="my-5">{t(active ? 'directory.noMatch' : 'adminui.empty')}</p>}
        {shops.last_page > 1 && <nav className="mt-5 flex flex-wrap items-center gap-3">
            {shops.prev_page_url && <Link className="market-action border" href={shops.prev_page_url}>{t('home.previous')}</Link>}
            <span>{t('home.page',{current:shops.current_page,last:shops.last_page})}</span>
            {shops.next_page_url && <Link className="market-action border" href={shops.next_page_url}>{t('home.next')}</Link>}
        </nav>}
    </AccountLayout>;
}
