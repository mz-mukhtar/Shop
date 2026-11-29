import { Link } from '@inertiajs/react';
import AccountLayout from '../../Components/AccountLayout';
import { buttonClass, quietClass } from '../../Components/Catalog';
import { useTranslation } from '../../hooks/useTranslation';

export default function Home({ expired, catalog, capacity, actions, atProductLimit, metrics, setup }) {
    const { t } = useTranslation();
    const firstProduct = catalog?.products === 0 && actions.create;
    return <AccountLayout title="owner.home" wide>
        <div className="space-y-4 rounded-xl border border-[#d1dfcf] bg-[#e9f0e4] p-4 sm:p-6">
            {setup && <section><h2 className="text-lg font-semibold">{t('work.first_sale')}</h2>
                <ol className="mt-2 list-inside list-decimal text-sm">{[[actions.create,'catalogui.create_product'],[actions.receive,'inventory.receive'],[actions.sell,'owner.sell']].filter(([url])=>url).map(([url,key])=><li key={key}>{t(key)}</li>)}</ol></section>}{firstProduct && <p>{t('owner.first_product')}</p>}
            {expired && <p role="status">{t('owner.read_only')}</p>}
            {atProductLimit && <p role="status">{t('catalogui.capacity')}</p>}
            {!expired && !atProductLimit && !actions.create && <p>{t('owner.catalog_read')}</p>}
            <div className="grid gap-2 sm:grid-cols-2">
                {firstProduct && <Link href={actions.create} className={buttonClass}>{t('catalogui.create_product')}</Link>}
                {actions.sell && !firstProduct && <Link href={actions.sell} className={buttonClass}>{t('owner.sell')}</Link>}
                {actions.receive && <Link href={actions.receive} className={!firstProduct && !actions.sell ? buttonClass : quietClass}>{t('inventory.receive')}</Link>}
                {actions.stock && <Link href={actions.stock} className={quietClass}>{t('owner.check_stock')}</Link>}
                {actions.today && <Link href={actions.today} className={quietClass}>{t('retail.today')}</Link>}
                {catalog && <Link href={catalog.url} className={quietClass}>{t('catalogui.products')}</Link>}
            </div>
        </div>
        {Object.keys(metrics).length>0 && <section className="mt-6"><h2 className="market-heading">{t('retail.today')}</h2><dl className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
            {Object.entries(metrics).map(([key,value])=>{const url=key==='open_drawers'?'/shop/sales':key==='low_stock'?'/shop/inventory?low=1':actions.today;
                return <div className="task-tile" key={key}><dt><Link className="underline" href={url}>{t(({net_sales:'retail.net_sales',low_stock:'inventory.low_stock'})[key] || 'work.'+key)}</Link></dt><dd className="text-xl font-semibold">{key==='net_sales'?(value/100).toFixed(2)+' ETB':value}</dd></div>;})}
        </dl></section>}
        {catalog && <dl className="mt-8 grid grid-cols-3 gap-2 border-t border-stone-200 pt-5">{['products', 'published', 'categories'].map(key =>
            <div key={key}><dt className="break-words text-sm text-stone-600">{t(key === 'published' ? 'owner.marked' : `catalogui.${key}`)}</dt><dd className="mt-1 text-2xl font-semibold">{catalog[key]}</dd></div>)}</dl>}
        {capacity && <section className="mt-6 rounded-lg bg-stone-50 p-4"><h2 className="font-semibold">{t('catalogui.subscription')}</h2>
            <p className="mt-2 text-sm">{t('catalogui.products')}: {capacity.products} / {capacity.product_limit}</p>
            <p className="text-sm">{t('adminui.staff')}: {capacity.staff} / {capacity.staff_limit}</p></section>}
    </AccountLayout>;
}
