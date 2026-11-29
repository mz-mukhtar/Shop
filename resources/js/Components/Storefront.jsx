import MobileMenu from './MobileMenu';
import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { useTranslation } from '../hooks/useTranslation';

export const primary = 'market-action bg-emerald-950 text-white hover:bg-emerald-800';
export const secondary = 'market-action border border-stone-300 bg-white text-emerald-950 hover:bg-stone-100';

export function StoreHeader({ main = 'catalog' }) {
    const { t, locale, changeLocale } = useTranslation();
    const { account, accountRoutes } = usePage().props;
    useEffect(() => { document.documentElement.lang = locale; }, [locale]);
    const controls = <><select aria-label={t('home.language')} className="min-h-11 max-w-28 bg-transparent text-sm" value={locale} onChange={e=>changeLocale(e.target.value)}>
                <option value="en">English</option><option value="am">አማርኛ</option><option value="om">Afaan Oromo</option>
            </select>{accountRoutes ? <Link className="inline-flex min-h-11 items-center text-sm font-semibold underline underline-offset-4" href={account ? (account.verified ? accountRoutes.account : accountRoutes.verification) : accountRoutes.login}>{t(account ? 'authui.account' : 'authui.login')}</Link> : <Link href="/login" className="inline-flex min-h-11 items-center text-sm font-semibold underline">{t('authui.login')}</Link>}</>;
    return <header className="market-header">
        <a href={'#' + main} className="sr-only focus:not-sr-only">{t('home.shops')}</a>
        <div className="market-wrap flex flex-wrap items-center justify-between gap-x-3 py-2">
            <Link href="/" className="inline-flex min-h-11 items-center gap-2 font-semibold tracking-tight"><span className="market-mark" aria-hidden="true">E</span>EthioNext Shop</Link>
            <div className="hidden items-center gap-3 lg:flex">{controls}</div><MobileMenu id="market-menu">{controls}</MobileMenu>
        </div>
    </header>;
}

export function Storefront({ title, main, children }) {
    return <div className="market-page"><Head title={title}/><StoreHeader main={main}/>{children}</div>;
}

export function MarketPager({ page }) {
    const { t } = useTranslation();
    return page.last_page > 1 && <nav className="my-6 flex flex-wrap items-center justify-between gap-3">
        {page.prev_page_url && <Link className={secondary} href={page.prev_page_url}>{t('home.previous')}</Link>}
        <span className="text-sm">{t('home.page',{current:page.current_page,last:page.last_page})}</span>
        {page.next_page_url && <Link className={secondary} href={page.next_page_url}>{t('home.next')}</Link>}
    </nav>;
}

export function Availability({ value }) {
    const { t } = useTranslation();
    const labels = { in_stock: 'home.inStock', out_of_stock: 'home.outOfStock', ask_shop: 'home.askShop' };
    return <span className={'market-stock market-stock-'+value}>{t(labels[value])}</span>;
}
