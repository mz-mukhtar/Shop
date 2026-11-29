import { Head, Link } from '@inertiajs/react';
import { useEffect } from 'react';
import ListingCard, { ProductImage } from '../../Components/ListingCard';
import { useTranslation } from '../../hooks/useTranslation';

const action = 'inline-flex min-h-11 items-center rounded-lg px-4 font-semibold underline focus-visible:outline-2';

export function DirectoryHeader() {
    const { t, locale, changeLocale } = useTranslation();
    useEffect(() => { document.documentElement.lang = locale; }, [locale]);
    return <header className="border-b border-stone-200 bg-white">
        <a href="#catalog" className="sr-only focus:not-sr-only">{t('home.shops')}</a>
        <div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2 px-4 py-2">
            <Link className={action} href="/">EthioNext Shop</Link>
            <select className="min-h-11 rounded-lg border px-2" aria-label={t('home.language')} value={locale} onChange={e => changeLocale(e.target.value)}>
                <option value="en">English</option><option value="am">አማርኛ</option><option value="om">Afaan Oromo</option>
            </select>
        </div>
    </header>;
}

function Contact({ shop }) {
    const { t } = useTranslation();
    return <div className="my-3 flex flex-wrap gap-2">
        {shop.phone && <a className={action + ' bg-emerald-900 text-white'} href={`tel:${shop.phone}`}>{t('home.call')}</a>}
        {shop.email && <a className={action + ' border border-stone-300'} href={`mailto:${shop.email}`}>{t('home.email')}</a>}
        {!shop.phone && !shop.email && <p className="text-sm">{shop.address || t('directory.noContact')}</p>}
    </div>;
}

export default function Catalog({ shop, product, products, q }) {
    const { t } = useTranslation();
    const shopPath = `/shops/${shop.id}`;
    return <div className="min-h-screen bg-stone-50 text-stone-900">
        <Head title={product?.name ?? shop.name} /><DirectoryHeader />
        <main id="catalog" className="mx-auto max-w-5xl space-y-4 px-4 py-5 wrap-anywhere">
            {product ? <>
                <Link className="inline-flex min-h-11 items-center text-emerald-900 underline" href={shopPath}>{shop.name}</Link>
                <h1 className="text-3xl font-semibold">{product.name}</h1>
                <p className="text-2xl font-semibold">{product.price} ETB / {product.unit}</p>
                <p>{t({ in_stock: 'home.inStock', out_of_stock: 'home.outOfStock', ask_shop: 'home.askShop' }[product.availability])}</p>
                <Contact shop={shop} />
                <ProductImage url={product.image_url} name={product.name} fallback={t('home.imageUnavailable')} />
                {product.description && <p className="whitespace-pre-wrap">{product.description}</p>}
                <Link className={action} href={shopPath}>{t('directory.browse')}</Link>
            </> : <>
                <h1 className="text-3xl font-semibold">{shop.name}</h1>
                {shop.description && <p>{shop.description}</p>}
                {shop.address && <p>{shop.address}</p>}
                <Contact shop={shop} />
                {Object.keys(shop.hours).length > 0 && <details><summary className="cursor-pointer py-3 font-semibold">{t('adminui.hours')}</summary>
                    <dl>{Object.entries(shop.hours).map(([day, value]) => <div className="flex gap-3" key={day}><dt>{day === 'Mon-Fri' ? t('adminui.Mon') + '–' + t('adminui.Fri') : t('adminui.' + day)}</dt><dd>{value}</dd></div>)}</dl>
                </details>}
                <h2 className="text-xl font-semibold">{t('catalogui.products')}</h2>
                <form action={shopPath} role="search" className="flex flex-wrap items-end gap-2">
                    <label className="min-w-0 flex-1 font-medium">{t('owner.product_name')}<input type="search" name="q" maxLength={100} defaultValue={q} className="mt-1 block min-h-11 w-full rounded-lg border px-3" /></label>
                    <button className={action + ' bg-emerald-900 text-white'}>{t('directory.find')}</button>
                    {q && <Link className={action} href={shopPath}>{t('directory.clear')}</Link>}
                </form>
                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{products.data.map(item => <li key={item.id} className="min-w-0 rounded-xl border border-stone-200 bg-white p-4">
                    <ListingCard product={item} heading="h3" href={`${shopPath}/products/${item.id}`} />
                    <p>{t({ in_stock: 'home.inStock', out_of_stock: 'home.outOfStock', ask_shop: 'home.askShop' }[item.availability])}</p>
                </li>)}</ul>
                {!products.data.length && <p>{t(q ? 'directory.noMatch' : 'home.noProducts')}</p>}
                {products.last_page > 1 && <nav className="flex flex-wrap items-center justify-between gap-3">
                    {products.prev_page_url && <Link className={action} href={products.prev_page_url}>{t('home.previous')}</Link>}
                    <span>{t('home.page',{current: products.current_page, last: products.last_page})}</span>
                    {products.next_page_url && <Link className={action} href={products.next_page_url}>{t('home.next')}</Link>}
                </nav>}
            </>}
        </main></div>;
}
