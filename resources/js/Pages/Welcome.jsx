import { useEffect } from 'react';
import ShopContact from '../Components/ShopContact';
import { Link } from '@inertiajs/react';
import ListingCard from '../Components/ListingCard';
import { Storefront, MarketPager, primary, secondary } from '../Components/Storefront';
import { useTranslation } from '../hooks/useTranslation';

export default function Welcome({ shops, plans, stats, filters }) {
    const { t } = useTranslation();
    useEffect(()=>{sessionStorage.setItem('directory-search',location.pathname+location.search);},[filters.q,filters.category,shops.current_page]);
    const filtered = Boolean(filters.q || filters.category);
    return <Storefront title="EthioNext Shop" main="directory">
        <main id="directory" className="market-wrap pb-12">
            <section className="market-search">
                <h1 className="market-title">{t('home.title')}</h1>
                <form action="/" role="search" className="mt-3 flex flex-wrap items-end gap-2">
                    <label className="min-w-36 flex-1 text-sm font-semibold">{t('directory.search')}<input className="market-input" type="search" name="q" defaultValue={filters.q} maxLength={100}/></label>
                    <button className={primary}>{t('directory.find')}</button>
                    <details className="basis-full text-sm" open={filters.category ? true : undefined}>
                        <summary className="inline-flex min-h-11 cursor-pointer items-center gap-2 font-semibold underline underline-offset-4">{t('directory.category')}</summary>
                        <label className="block max-w-sm">{t('directory.category')}<input className="market-input" name="category" defaultValue={filters.category} list="categories" maxLength={100}/></label>
                        <datalist id="categories">{[...new Set(shops.data.map(s=>s.category).filter(Boolean))].map(c=><option key={c} value={c}/>)}</datalist>
                    </details>
                </form>
                {filtered && <Link className={secondary} href="/">{t('directory.clear')}</Link>}
            </section>
            <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2"><h2 className="market-heading">{t('home.shops')}</h2><span className="text-sm text-stone-600">{t('home.publicTotals',stats)}</span></div>
            <div className="market-results">{shops.data.map((shop, shopIndex)=><article className="market-shop" key={shop.id}>
                <div className="mb-3 flex flex-wrap items-center justify-between gap-x-4">
                    <div className="min-w-0"><h3 className="text-xl font-semibold"><Link href={'/shops/'+shop.id} className="inline-flex min-h-11 items-center hover:underline">{shop.name}</Link></h3>
                    {shop.address && <p className="text-sm text-stone-600">{shop.address}</p>}</div>
                </div>
                {shop.products.length ? <ul className="market-grid">{shop.products.map((product, productIndex)=><li key={product.id}><ListingCard eager={shopIndex === 0 && productIndex === 0} product={product} shop={shop.name} href={'/shops/'+shop.id+'/products/'+product.id}/></li>)}</ul> : <p>{t('home.noProducts')}</p>}
                <div className="mt-3"><ShopContact shop={shop}/></div>
                {shop.product_count > shop.products.length && <Link className="mt-2 inline-flex min-h-11 items-center font-semibold underline" href={'/shops/'+shop.id+(filters.q && !shop.name.toLowerCase().includes(filters.q.toLowerCase()) ? '?q='+encodeURIComponent(filters.q) : '')}>{t('directory.browse')} · {t('home.selection',{shown:shop.products.length,total:shop.product_count})}</Link>}
            </article>)}</div>
            {!shops.data.length && <section className="market-shop"><h3 className="font-semibold">{t(filtered?'directory.noMatch':'home.empty')}</h3>{filtered ? <Link className={secondary} href="/">{t('directory.clear')}</Link> : <p>{t('home.emptyText')}</p>}</section>}
            <MarketPager page={shops}/>
            {!!plans.length && <details className="mt-8 border-t border-stone-300 py-3"><summary className="min-h-11 cursor-pointer py-2 font-semibold">{t('home.plans')}</summary><ul className="grid gap-4 sm:grid-cols-3">{plans.map(plan=><li key={plan.id} className="rounded-xl bg-white p-4"><h3 className="font-semibold">{plan.name}</h3><p>{plan.tagline}</p><p>{plan.price} ETB {t('home.month')}</p></li>)}</ul></details>}
        </main><footer className="market-wrap py-4 text-sm text-stone-600">{t('home.eyebrow')}</footer>
    </Storefront>;
}
