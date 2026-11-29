import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from '../hooks/useTranslation';

export function ProductImage({ url, name, fallback }) {
    const [failed, setFailed] = useState(false);

    if (!url || failed) {
        return <div role="img" aria-label={fallback} className="flex h-40 items-center justify-center rounded-xl bg-stone-100 text-emerald-800"><svg aria-hidden="true" viewBox="0 0 48 48" className="h-12 w-12 fill-none stroke-current" strokeWidth="1.5"><path d="m9 16 15-8 15 8v17l-15 8-15-8Z" /><path d="m9 16 15 8 15-8M24 24v17M16 12l15 8" /></svg></div>;
    }
    return <img src={url} alt={name} loading="lazy" referrerPolicy="no-referrer" onError={() => setFailed(true)} className="h-40 w-full rounded-xl bg-stone-100 object-contain p-3" />;
}

export default function ListingCard({ product, heading: Heading = 'h4', href }) {
    const { t } = useTranslation();
    return <>
        <ProductImage key={product.image_url ?? product.id} url={product.image_url} name={product.name} fallback={t('home.imageUnavailable')} />
        <Heading className="mt-4 break-words font-medium">{href ? <Link href={href} className="inline-flex min-h-11 items-center text-emerald-900 underline">{product.name}</Link> : product.name}</Heading>
        {product.description && <p className="mt-1 line-clamp-2 break-words text-sm text-stone-600">{product.description}</p>}
        <p className="mt-3 font-semibold tabular-nums">{product.price} <span className="text-xs font-normal text-stone-500">ETB / {product.unit}</span></p>
    </>;
}
