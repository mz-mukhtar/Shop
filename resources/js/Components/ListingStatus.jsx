import { Link } from '@inertiajs/react';
import { useTranslation } from '../hooks/useTranslation';

export function visibilityLabel(archived, published, blocker) {
    if (archived) return 'owner.archived_hidden';
    if (!published) return 'catalogui.unpublished';
    return blocker ? 'owner.marked_hidden' : 'owner.visible';
}

export default function ListingStatus({ listing }) {
    const { t } = useTranslation();
    const { archived, published, blocker, settings } = listing;
    return <section aria-live="polite" className="rounded-lg border border-stone-200 bg-stone-50 p-4">
        <h2 className="font-semibold">{t(visibilityLabel(archived, published, blocker))}</h2>
        {!archived && <p className="mt-1 text-sm text-stone-700">{t(blocker ? `owner.${blocker}` : published ? 'owner.directory_selection' : 'owner.draft_help')}</p>}
        {settings && <Link href={settings} className="inline-flex min-h-11 items-center text-sm text-emerald-900 underline">{t('adminui.settings')}</Link>}
    </section>;
}
