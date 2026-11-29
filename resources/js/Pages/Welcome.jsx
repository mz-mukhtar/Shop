import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useTranslation } from '../hooks/useTranslation';

function ProductImage({ url, name, fallback }) {
    const [failed, setFailed] = useState(false);

    if (!url || failed) {
        return <div role="img" aria-label={fallback} className="flex h-40 items-center justify-center rounded-xl bg-stone-100 text-emerald-800"><svg aria-hidden="true" viewBox="0 0 48 48" className="h-12 w-12 fill-none stroke-current" strokeWidth="1.5"><path d="m9 16 15-8 15 8v17l-15 8-15-8Z" /><path d="m9 16 15 8 15-8M24 24v17M16 12l15 8" /></svg></div>;
    }
    return <img src={url} alt={name} loading="lazy" referrerPolicy="no-referrer" onError={() => setFailed(true)} className="h-40 w-full rounded-xl bg-stone-100 object-contain p-3" />;
}

export default function Welcome({ shops, plans, stats }) {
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
                <section className="py-14 sm:py-20">
                    <p className="mb-4 text-sm font-semibold tracking-wide text-emerald-800">{t('home.eyebrow')}</p>
                    <h1 className="max-w-3xl text-4xl font-semibold leading-tight tracking-tight text-emerald-950 sm:text-6xl">{t('home.title')}</h1>
                    <p className="mt-6 max-w-2xl text-lg leading-relaxed text-stone-600">{t('home.intro')}</p>
                    <p className="mt-8 text-sm text-stone-500">{t('home.publicTotals', { shops: stats.shops, products: stats.products })}</p>
                </section>
                <section id="directory" aria-labelledby="directory-heading" className="scroll-mt-5">
                    <h2 id="directory-heading" className="mb-6 text-2xl font-semibold tracking-tight">{t('home.shops')}</h2>
                    {shops.data.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-stone-300 bg-white px-6 py-14 text-center">
                            <h3 className="text-lg font-semibold">{t('home.empty')}</h3><p className="mt-2 text-stone-500">{t('home.emptyText')}</p>
                        </div>
                    ) : <div className="space-y-8">{shops.data.map((shop) => (
                        <article key={shop.id} className="overflow-hidden rounded-2xl border border-stone-200 bg-white">
                            <div className="flex flex-wrap items-start justify-between gap-4 border-b border-stone-100 p-6">
                                <div className="min-w-0 max-w-2xl break-words">
                                    {shop.category && <p className="mb-1 text-xs font-semibold uppercase tracking-wider text-emerald-700">{shop.category}</p>}
                                    <h3 className="text-xl font-semibold">{shop.name}</h3>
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
                                    <ProductImage key={product.image_url ?? product.id} url={product.image_url} name={product.name} fallback={t('home.imageUnavailable')} />
                                    <h4 className="mt-4 break-words font-medium">{product.name}</h4>
                                    {product.description && <p className="mt-1 line-clamp-2 text-sm text-stone-500">{product.description}</p>}
                                    <p className="mt-3 font-semibold tabular-nums">{product.price} <span className="text-xs font-normal text-stone-500">ETB / {product.unit}</span></p>
                                    <p className={`mt-2 inline-flex rounded-full px-2.5 py-1 text-xs font-medium ${product.availability === 'in_stock' ? 'bg-emerald-50 text-emerald-800' : 'bg-stone-100 text-stone-600'}`}><span className="sr-only">{t('home.availability')}: </span>{t(product.availability === 'in_stock' ? 'home.inStock' : 'home.outOfStock')}</p>
                                </li>
                            ))}</ul> : <p className="p-6 text-sm text-stone-500">{t('home.noProducts')}</p>}
                            {shop.product_count > shop.products.length && <p className="px-6 pb-5 text-xs text-stone-500">{t('home.selection', { shown: shop.products.length, total: shop.product_count })}</p>}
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
