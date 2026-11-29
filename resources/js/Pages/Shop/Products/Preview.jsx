import { Link, useForm } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import ListingCard from '../../../Components/ListingCard';
import ListingStatus from '../../../Components/ListingStatus';
import { buttonClass, quietClass } from '../../../Components/Catalog';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Preview({ product, listing }) {
    const { t } = useTranslation();
    const form = useForm({});
    function publish() {
        form.transform(() => ({ published: !listing.published, lock_version: listing.version }));
        form.patch(listing.action);
    }
    return <AccountLayout title="owner.preview" wide>
        <div className="max-w-md space-y-5">
            <article className="rounded-xl border border-stone-200 p-4"><ListingCard product={product} heading="h2" /></article>
            <ListingStatus listing={listing} />
            {!listing.action && !listing.archived && !listing.blocker && <p>{t('owner.publish_denied')}</p>}
            <div className="flex flex-wrap gap-3">
                {listing.action && <button type="button" disabled={form.processing} onClick={publish} className={buttonClass}>
                    {t(form.processing ? 'authui.working' : listing.published ? 'owner.unpublish' : 'owner.publish')}</button>}
                <Link href={listing.details} className={quietClass}>{t('catalogui.product_details')}</Link>
            </div>
        </div>
    </AccountLayout>;
}
