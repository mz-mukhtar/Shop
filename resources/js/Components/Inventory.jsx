import { Link } from '@inertiajs/react';
import { quietClass } from './Catalog';
import { useTranslation } from '../hooks/useTranslation';

export function InventoryLinks({ links = {} }) {
    const { t } = useTranslation();
    return <nav aria-label={t('inventory.title')} className="mb-6 flex flex-wrap gap-2">{Object.entries(links).filter(([, url]) => url).map(([name, url]) => <Link key={name} href={url} className={quietClass}>{t(`inventory.${name}`)}</Link>)}</nav>;
}
export function InventoryErrors({ errors }) {
    const { t } = useTranslation();
    const fields = Object.entries(errors).filter(([key]) => key !== 'operation');
    return fields.length > 0 && <div role="alert" className="my-4 rounded-lg bg-red-50 p-4 text-sm text-red-800">{fields.map(([key, value]) => <p key={key}>{key.startsWith('lines.') && <strong>{t('inventory.line')} {Number(key.split('.')[1]) + 1} · </strong>}{t(typeof value === 'string' && value.startsWith('inventory.') ? value : 'catalogui.invalid')}</p>)}</div>;
}
export function InventoryTable({ headings, children }) {
    const { t } = useTranslation();
    return <div className="my-5 max-w-full overflow-x-auto rounded-xl border border-stone-200"><table className="w-full text-left text-sm"><thead className="bg-stone-50"><tr>{headings.map(heading => <th scope="col" key={heading} className="whitespace-nowrap px-4 py-3 font-semibold">{t(heading)}</th>)}</tr></thead><tbody className="divide-y divide-stone-100">{children}</tbody></table></div>;
}
export const cell = 'px-4 py-3 align-top';
export function LegacyNotice() {
    const { t } = useTranslation();
    return <p role="status" className="my-4 rounded-lg bg-amber-50 p-4 text-sm text-amber-950">{t('inventory.legacy_pending')}</p>;
}
