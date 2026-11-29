import { useEffect } from 'react';
import ShopContact from '../../Components/ShopContact';
import { Link } from '@inertiajs/react';
import ListingCard, { ProductImage } from '../../Components/ListingCard';
import { Availability, MarketPager, Storefront, primary, secondary } from '../../Components/Storefront';
import { useTranslation } from '../../hooks/useTranslation';

function Contact({ shop, product }) {
    const { t } = useTranslation();
    return <section className="space-y-2 text-sm">
        {shop.address && <p>{shop.address}</p>}
        <ShopContact shop={shop} product={product}/>
        {Object.keys(shop.hours ?? {}).length > 0 && <details><summary className="min-h-11 cursor-pointer py-3 font-semibold">{t('adminui.hours')}</summary>
            <dl>{Object.entries(shop.hours).map(([day, value]) => <div className="flex gap-3" key={day}><dt>{day === 'Mon-Fri' ? t('adminui.Mon') + '–' + t('adminui.Fri') : t('adminui.' + day)}</dt><dd>{value}</dd></div>)}</dl>
        </details>}
    </section>;
}

export default function Catalog({ shop, product, products, q }) {
    const { t } = useTranslation();
    const shopPath = `/shops/${shop.id}`;
    const lastPath = (key, path) => {
        const saved = sessionStorage.getItem(key);
        if (saved && (saved === path || saved.startsWith(path+'?'))) return saved;
        return path;
    };
    useEffect(()=>{if (!product) sessionStorage.setItem('catalog-'+shop.id,shopPath+location.search);},[shop.id,product,q,products?.current_page,shopPath]);
    return <Storefront title={product?.name ?? shop.name}>
        <main id="catalog" className="market-wrap py-5">
            {product ? <article className="market-shop grid gap-5 md:grid-cols-2">
                <div className="space-y-3 md:col-start-2 md:row-start-1">
                    <Link className="inline-flex min-h-11 items-center font-semibold underline" href={lastPath('catalog-'+shop.id,shopPath)}>{shop.name}</Link>
                    <h1 className="market-title">{product.name}</h1>
                    <p className="text-2xl font-semibold">{product.price} ETB / {product.unit}</p>
                    <Availability value={product.availability}/><Contact shop={shop} product={product}/>
                    {product.description && <p className="whitespace-pre-line">{product.description}</p>}
                    <Link className={secondary} href={lastPath('directory-search','/')}>{t('home.shops')}</Link>
                </div>
                <div className={'overflow-hidden rounded-xl md:col-start-1 md:row-start-1 '+(product.image_url?'h-48 sm:h-72 lg:h-80':'h-20 md:h-40')}><ProductImage eager key={product.image_url} url={product.image_url} name={product.name} fallback={t('home.imageUnavailable')}/></div>
            </article> : <>
                <Link className="workspace-tab mb-2" href={lastPath('directory-search','/')}>{t('home.shops')}</Link>
                <section className="market-shop grid items-start gap-4 sm:grid-cols-2"><div><h1 className="market-title">{shop.name}</h1>
                    {shop.description && <p className="mt-2">{shop.description}</p>}</div><Contact shop={shop}/></section>
                <h2 className="market-heading">{t('catalogui.products')}</h2>
                <form action={shopPath} role="search" className="my-3 flex max-w-xl flex-wrap items-end gap-2">
                    <label className="min-w-36 flex-1 text-sm font-semibold">{t('owner.product_name')}<input type="search" name="q" maxLength={100} defaultValue={q} className="market-input"/></label>
                    <button className={primary}>{t('directory.find')}</button>{q && <Link className={secondary} href={shopPath}>{t('directory.clear')}</Link>}
                </form>
                <ul className="market-grid">{products.data.map((item, index) => <li key={item.id}><ListingCard eager={index === 0} product={item} heading="h3" href={`${shopPath}/products/${item.id}`}/></li>)}</ul>
                {!products.data.length && <p className="market-shop">{t(q ? 'directory.noMatch' : 'home.noProducts')}</p>}
                <MarketPager page={products}/>
            </>}
        </main>
    </Storefront>;
}
