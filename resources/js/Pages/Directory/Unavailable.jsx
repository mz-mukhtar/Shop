import { Head, Link } from '@inertiajs/react';
import { StoreHeader } from '../../Components/Storefront';
import { useTranslation } from '../../hooks/useTranslation';

export default function Unavailable() {
    const { t } = useTranslation();
    return <><Head title={t('directory.unavailable')} /><StoreHeader /><main id="catalog" className="mx-auto max-w-xl px-5 py-10">
        <h1 className="text-2xl font-semibold">{t('directory.unavailable')}</h1>
        <Link href="/" className="mt-4 inline-flex min-h-11 items-center text-emerald-900 underline">{t('home.shops')}</Link>
    </main></>;
}
