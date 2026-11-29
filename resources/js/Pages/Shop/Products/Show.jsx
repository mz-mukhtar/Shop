import { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import ListingStatus from '../../../Components/ListingStatus';
import { Lifecycle, ProductPicture, buttonClass, quietClass, inputClass } from '../../../Components/Catalog';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Show({ product, listing, permissions, mediaAvailable, indexUrl }) {
    const { t } = useTranslation();
    const image = useForm({ image: null });
    const [copyState, setCopyState] = useState(null);
    async function copy() {
        try {
            await navigator.clipboard.writeText(listing.publicUrl);
            setCopyState('directory.copied');
        } catch {
            setCopyState('directory.copyManual');
        }
    }
    function upload(event) {
        event.preventDefault();
        const element = event.currentTarget;
        image.transform(data => ({ ...data, lock_version: product.lock_version }));
        image.post(product.image_action, { forceFormData: true, onSuccess: () => { image.reset('image'); element.reset(); } });
    }
    function remove() {
        image.transform(() => ({ lock_version: product.lock_version }));
        image.delete(product.image_delete_action, { onSuccess: () => image.reset('image') });
    }
    return <AccountLayout title="catalogui.product_details" wide>
        <h2 className="mb-4 break-words text-xl font-semibold">{product.name}</h2>
        <div className="grid min-w-0 gap-5 md:grid-cols-2">
            <div className="space-y-4">
                <ListingStatus listing={listing} />
                {listing.preview && <Link href={listing.preview} className={buttonClass}>{t('owner.preview')}</Link>}
                {listing.publicUrl && <div className="space-y-2">
                    <div className="flex flex-wrap gap-2"><button className={quietClass} onClick={copy}>{t('directory.copy')}</button>
                    <Link className={quietClass} href={listing.labelUrl}>{t('directory.print')}</Link></div>
                    {copyState && <p role="status">{t(copyState)}</p>}
                    {copyState === 'directory.copyManual' && <input aria-label={t('directory.copy')} className={inputClass} readOnly value={listing.publicUrl} onFocus={e => e.target.select()} />}
                </div>}
                {listing.preview && !listing.archived && !listing.publicUrl && !listing.needsOrigin && <p>{t('work.label_block')}</p>}
                {listing.needsOrigin && <p>{t('directory.origin')}</p>}
                {product.image_url && <div className="flex h-40 items-center justify-center overflow-hidden rounded-xl bg-stone-50">
                    <ProductPicture src={product.image_url} name={product.name} /></div>}
                {!product.image_url && <p className="text-sm text-stone-600">{t(listing.preview && !listing.archived ? 'owner.no_photo' : 'catalogui.no_image')}</p>}
                {permissions.manage && !product.archived && (mediaAvailable ? <form onSubmit={upload} className="space-y-2">
                    <label className="block font-medium">{t(product.image_url ? 'owner.replace_photo' : 'owner.add_photo')}
                        <input name="image" type="file" accept="image/png,image/jpeg,image/webp" required disabled={image.processing}
                            aria-invalid={!!image.errors.image} aria-describedby={image.errors.image ? 'photo-error photo-help' : 'photo-help'} onChange={e => image.setData('image', e.target.files[0])} className={`${inputClass} mt-2 text-sm`} /></label>
                    <p id="photo-help" className="text-sm text-stone-600">{t('catalogui.image_help')}</p>
                    {image.errors.image && <p id="photo-error" role="alert" className="text-sm text-red-800">{t(image.errors.image.startsWith('catalogui.') ? image.errors.image : 'catalogui.image_invalid')}</p>}
                    {image.processing && <progress className="w-full" aria-label={t('catalogui.upload')} value={image.progress?.percentage} max="100" />}
                    <div className="flex flex-wrap gap-2">
                        {image.data.image && <button disabled={image.processing} className={quietClass}>{t(image.processing ? 'authui.working' : 'catalogui.upload')}</button>}
                        {product.image_url && <button type="button" disabled={image.processing} onClick={remove} className={quietClass}>{t('catalogui.remove_image')}</button>}
                    </div>
                </form> : <p role="status">{t('catalogui.media_unavailable')}</p>)}

            </div>
            <div className="min-w-0 space-y-4">
                <dl className="grid grid-cols-[auto_1fr] gap-3 text-sm">
                    {[['sku', product.sku], ['barcode', product.barcode], ['category', product.category_name], ['selling_price', product.selling_price + ' ETB'], ['unit', product.unit], ['low_stock_threshold', product.low_stock_threshold]].map(([key, value]) =>
                        <div key={key} className="contents"><dt className="text-stone-600">{t(`catalogui.${key}`)}</dt><dd className="min-w-0 break-words">{value ?? '—'}</dd></div>)}
                </dl>
                {product.description && <p className="whitespace-pre-wrap break-words">{product.description}</p>}
                {product.specifications.length > 0 && <dl>{product.specifications.map(spec =>
                    <div className="flex flex-wrap gap-2 break-all" key={spec.key}><dt>{spec.key}</dt><dd>{spec.value}</dd></div>)}</dl>}
                <div className="flex flex-wrap gap-2">{permissions.manage && <>
                    {!product.archived && <Link className={quietClass} href={product.edit_url}>{t('catalogui.edit')}</Link>}<Lifecycle record={product} /></>}
                    <Link href={indexUrl} className={quietClass}>{t('catalogui.products')}</Link>
                </div>
            </div>
        </div>
    </AccountLayout>;
}
