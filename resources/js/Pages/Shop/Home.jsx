import { Link } from '@inertiajs/react';
import AccountLayout from '../../Components/AccountLayout';
import { quietClass } from '../../Components/Catalog';
import { useTranslation } from '../../hooks/useTranslation';

export default function Home({ shop, expired, catalog, capacity }) {
    const { t } = useTranslation();
    return <AccountLayout title="adminui.portal" wide><p className="mb-6 text-stone-600">{shop.name}</p>{expired && <p role="status" className="mb-5 rounded-lg bg-amber-50 p-4">{t('adminui.expired')}</p>}{catalog && <><div className="grid gap-4 sm:grid-cols-3">{['products', 'published', 'categories'].map(key => <article key={key} className="rounded-xl border border-stone-200 bg-stone-50 p-5"><h2 className="text-sm text-stone-500">{t(`catalogui.${key}`)}</h2><p className="mt-3 text-3xl font-semibold text-emerald-950">{catalog[key]}</p></article>)}</div><Link href={catalog.url} className={`${quietClass} mt-6`}>{t('catalogui.products')}</Link></>}{capacity && <section className="mt-8 rounded-xl border border-stone-200 p-5"><h2 className="font-semibold">{t('catalogui.subscription')}</h2><p className="mt-3 text-sm">{t('catalogui.products')}: {capacity.products} / {capacity.product_limit}</p><p className="mt-2 text-sm">{t('adminui.staff')}: {capacity.staff} / {capacity.staff_limit}</p></section>}</AccountLayout>;
}
