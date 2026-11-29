import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from '../hooks/useTranslation';
import { Availability } from './Storefront';

export function ProductImage({ url, name, fallback, eager = false }) {
    const [failed, setFailed] = useState(false);
    if (!url || failed) return <div role="img" aria-label={fallback} className="market-placeholder">
        <svg aria-hidden="true" viewBox="0 0 48 48" className="size-10 fill-none stroke-current" strokeWidth="1.5"><path d="m9 16 15-8 15 8v17l-15 8-15-8Z M9 16l15 8 15-8 M24 24v17 M16 12l15 8"/></svg>
    </div>;
    return <img src={url} alt={name} loading={eager ? 'eager' : 'lazy'} referrerPolicy="no-referrer" onError={()=>setFailed(true)} className="market-image"/>;
}

export default function ListingCard({ product, heading: Heading = 'h4', href, shop, eager = false }) {
    const { t } = useTranslation();
    return <div className="market-product">
        <div className="market-thumb"><ProductImage eager={eager} key={product.image_url ?? product.id} url={product.image_url} name={product.name} fallback={t('home.imageUnavailable')}/></div>
        <div className="min-w-0 self-center">
            {shop && <p className="truncate text-xs text-stone-600">{shop}</p>}
            <Heading className="font-semibold leading-snug">{href ? <Link className="inline-flex min-h-11 items-center text-emerald-950 hover:underline" href={href}>{product.name}</Link> : product.name}</Heading>
            <p className="font-semibold tabular-nums">{product.price} <span className="text-sm font-normal">ETB / {product.unit}</span></p>
            {product.availability && <Availability value={product.availability}/>}
            {!href && product.description && <p className="mt-2 text-sm">{product.description}</p>}
        </div>
    </div>;
}
