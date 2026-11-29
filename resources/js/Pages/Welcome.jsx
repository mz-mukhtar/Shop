import { Head, Link, usePage } from '@inertiajs/react';
import ListingCard from '../Components/ListingCard';
import { useEffect } from 'react';
import { useTranslation } from '../hooks/useTranslation';

export default function Welcome({ shops, plans, stats, filters }) {
    const { t, locale, changeLocale } = useTranslation();
    const { account, accountRoutes } = usePage().props;

    useEffect(() => {
        document.documentElement.lang = locale;
    }, [locale]);

    return (
        <div className="min-h-screen bg-stone-50 text-stone-900">
            <Head title="EthioNext Shop" />
            <a href="#directory" className="sr-only focus:not-sr-only focus:absolute focus:z-10 focus:bg-white focus:p-4">{t('home.shops')}</a>
            <header className="border-b border-stone-200 bg-white">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-5 py-5 sm:px-8">
                    <span className="text-xl font-bold tracking-tight text-emerald-950">EthioNext<span className="ml-1 font-normal text-stone-500">Shop</span></span>
                    <Link href={account ? (account.verified ? accountRoutes.account : accountRoutes.verification) : accountRoutes.login} className="text-sm font-medium text-emerald-900 underline">{t(account ? 'authui.account' : 'authui.login')}</Link>
                    <label className="flex items-center gap-2 text-sm text-stone-600">
                        {t('switcher.label')}
                        <select aria-label={t('home.language')} value={locale} onChange={(event) => changeLocale(event.target.value)} className="rounded-lg border border-stone-300 bg-white px-3 py-2 focus:outline-2 focus:outline-offset-2 focus:outline-emerald-700">
                            <option value="en">English</option><option value="am">አማርኛ</option><option value="om">Afaan Oromo</option>
                        </select>
                    </label>
                </div>
            </header>
            <main className="mx-auto max-w-6xl px-5 pb-16 sm:px-8">
                <section className="py-6 sm:py-12">
                    <p className="mb-4 text-sm font-semibold tracking-wide text-emerald-800">{t('home.eyebrow')}</p>
                    <h1 className="max-w-3xl text-4xl font-semibold leading-tight tracking-tight text-emerald-950 sm:text-6xl">{t('home.title')}</h1>
                    <p className="mt-6 max-w-2xl text-lg leading-relaxed text-stone-600">{t('home.intro')}</p>
                    <p className="mt-8 text-sm text-stone-500">{t('home.publicTotals', { shops: stats.shops, products: stats.products })}</p>
                </section>
                <section id="directory" aria-labelledby="directory-heading" className="scroll-mt-5">
                    <h2 id="directory-heading" className="mb-6 text-2xl font-semibold tracking-tight">{t('home.shops')}</h2>
                    <form action="/" role="search" className="mb-6 grid items-end gap-3 rounded-xl bg-white p-4 sm:grid-cols-[2fr_1fr_auto]">
                        <label className="font-medium">{t('directory.search')}<input className="mt-1 block min-h-11 w-full rounded-lg border px-3" name="q" type="search" defaultValue={filters.q} maxLength={100} /></label>
                        <label className="font-medium">{t('directory.category')}<input className="mt-1 block min-h-11 w-full rounded-lg border px-3" name="category" defaultValue={filters.category} list="categories" maxLength={100} /></label>
                        <datalist id="categories">{[...new Set(shops.data.map(shop => shop.category).filter(Boolean))].map(name => <option key={name} value={name} />)}</datalist>
                        <button className="min-h-11 rounded-lg bg-emerald-900 px-5 font-semibold text-white">{t('directory.find')}</button>
                        {(filters.q || filters.category) && <Link href="/" className="inline-flex min-h-11 items-center underline">{t('directory.clear')}</Link>}
                    </form>
                    {shops.data.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-stone-300 bg-white px-6 py-14 text-center">
                            <h3 className="text-lg font-semibold">{t(filters.q || filters.category ? 'directory.noMatch' : 'home.empty')}</h3><p className="mt-2 text-stone-500">{filters.q || filters.category ? null : t('home.emptyText')}</p>
                        </div>
                    ) : <div className="space-y-8">{shops.data.map((shop) => (
                        <article key={shop.id} className="overflow-hidden rounded-2xl border border-stone-200 bg-white">
                            <div className="flex flex-wrap items-start justify-between gap-4 border-b border-stone-100 p-6">
                                <div className="min-w-0 max-w-2xl break-words">
                                    {shop.category && <p className="mb-1 text-xs font-semibold uppercase tracking-wider text-emerald-700">{shop.category}</p>}
                                    <h3 className="wrap-anywhere text-xl font-semibold"><Link href={`/shops/${shop.id}`} className="inline-flex min-h-11 items-center underline">{shop.name}</Link></h3>
                                    {shop.description && <p className="mt-2 text-sm leading-relaxed text-stone-600">{shop.description}</p>}
                                    {shop.address && <p className="mt-2 text-sm text-stone-500">{shop.address}</p>}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {shop.phone && <a href={`tel:${shop.phone}`} className="rounded-lg bg-emerald-900 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus:outline-2 focus:outline-offset-2 focus:outline-emerald-700">{t('home.call')}</a>}
                                    {shop.email && <a href={`mailto:${shop.email}`} className="rounded-lg border border-stone-300 px-4 py-2 text-sm font-medium hover:bg-stone-50">{t('home.email')}</a>}
                                </div>
                            </div>
                            {shop.products.length ? <ul className="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-3">{shop.products.map((product) => (
                                <li key={product.id} className="min-w-0">
                                    <ListingCard product={product} href={`/shops/${shop.id}/products/${product.id}`} />
                                    <p className={`mt-2 inline-flex rounded-full px-2.5 py-1 text-xs font-medium ${product.availability === 'in_stock' ? 'bg-emerald-50 text-emerald-800' : 'bg-stone-100 text-stone-600'}`}><span className="sr-only">{t('home.availability')}: </span>{t({ in_stock: 'home.inStock', out_of_stock: 'home.outOfStock', ask_shop: 'home.askShop' }[product.availability])}</p>
                                </li>
                            ))}</ul> : <p className="p-6 text-sm text-stone-500">{t('home.noProducts')}</p>}
                            {shop.product_count > shop.products.length && <p className="px-6 pb-5 text-xs text-stone-500"><Link href={`/shops/${shop.id}${filters.q && !shop.name.toLowerCase().includes(filters.q.toLowerCase()) ? '?q=' + encodeURIComponent(filters.q) : ''}`} className="inline-flex min-h-11 items-center underline">{t('directory.browse')} · {t('home.selection', { shown: shop.products.length, total: shop.product_count })}</Link></p>}
                        </article>
                    ))}</div>}
                    {shops.last_page > 1 && <nav aria-label="Pagination" className="mt-8 flex flex-wrap items-center justify-between gap-4 text-sm">
                        <div>{shops.prev_page_url && <Link href={shops.prev_page_url} className="rounded-lg border border-stone-300 bg-white px-4 py-2">{t('home.previous')}</Link>}</div>
                        <span className="text-stone-500">{t('home.page', { current: shops.current_page, last: shops.last_page })}</span>
                        <div>{shops.next_page_url && <Link href={shops.next_page_url} className="rounded-lg border border-stone-300 bg-white px-4 py-2">{t('home.next')}</Link>}</div>
                    </nav>}
                </section>
                {plans.length > 0 && <section className="mt-16 border-t border-stone-200 pt-10" aria-labelledby="plans-heading">
                    <h2 id="plans-heading" className="text-2xl font-semibold">{t('home.plans')}</h2>
                    <ul className="mt-6 grid gap-4 sm:grid-cols-3">{plans.map((plan) => <li key={plan.id} className="rounded-xl border border-stone-200 bg-white p-5"><h3 className="font-medium">{plan.name}</h3>{plan.tagline && <p className="mt-2 text-sm text-stone-500">{plan.tagline}</p>}<p className="mt-4 font-semibold">{plan.price} ETB <span className="text-xs font-normal text-stone-500">{t('home.month')}</span></p></li>)}</ul>
                </section>}
            </main>
            <footer className="border-t border-stone-200 px-5 py-7 text-center text-sm text-stone-500">{t('home.footer')}</footer>
        </div>
    );
}
