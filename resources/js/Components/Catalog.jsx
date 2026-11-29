import { Link, useForm } from '@inertiajs/react';
import { useEffect, useId, useRef, useState } from 'react';
import { useTranslation } from '../hooks/useTranslation';

export const inputClass = 'w-full min-w-0 rounded-lg border border-stone-300 bg-white px-3 py-2.5 focus:outline-2 focus:outline-offset-2 focus:outline-emerald-700';
export const buttonClass = 'inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 focus:outline-2 focus:outline-offset-2 focus:outline-emerald-700 disabled:opacity-50';
export const quietClass = 'inline-flex min-h-11 items-center justify-center rounded-lg border border-stone-300 px-4 py-2.5 text-sm font-medium text-emerald-950 hover:bg-stone-100 focus:outline-2 focus:outline-emerald-700 disabled:opacity-50';

export function Errors({ errors = {} }) {
    const { t } = useTranslation();
    return Object.keys(errors).length > 0 && <div role="alert" className="my-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800"><ul className="list-inside list-disc space-y-1">{Object.entries(errors).map(([key, value]) => <li key={key}>{t(`catalogui.${key.split('.')[0]}`).startsWith('catalogui.') ? t('catalogui.field') : t(`catalogui.${key.split('.')[0]}`)}: {t(value.startsWith('catalogui.') || value.startsWith('adminui.') || value.startsWith('authui.') ? value : 'catalogui.invalid')}</li>)}</ul></div>;
}
export function Input({ name, label, form, type = 'text', multiline = false, children, hint, ...props }) {
    const { t } = useTranslation();
    const id = useId();
    const error = form.errors[name];
    const Component = children ? 'select' : multiline ? 'textarea' : 'input';
    return <div className="min-w-0">
        <label htmlFor={id} className="block text-sm font-medium">{t(label || `catalogui.${name}`)}</label>
        <Component id={id} name={name} type={Component === 'input' ? type : undefined}
            value={form.data[name] ?? ''} onChange={e => form.setData(name, e.target.value)}
            aria-invalid={!!error} aria-describedby={error || hint ? `${id}-help` : undefined} className={`${inputClass} mt-2`} {...props}>{children}</Component>
        {(error || hint) && <p id={`${id}-help`} className={`mt-1 text-sm ${error ? 'text-red-800' : 'text-stone-600'}`}>
            {t(error ? (error.startsWith('catalogui.') ? error : 'catalogui.invalid') : hint)}</p>}
    </div>;
}
export function Pagination({ links = [] }) {
    const { t } = useTranslation();
    return <nav aria-label={t('catalogui.pagination')} className="mt-6 flex flex-wrap gap-2">{links.map((link, i) => link.url ? <Link key={i} href={link.url} aria-current={link.active ? 'page' : undefined} className={`${quietClass} ${link.active ? 'bg-emerald-50' : ''}`}>{i === 0 ? t('catalogui.previous') : i === links.length - 1 ? t('catalogui.next') : link.label}</Link> : null)}</nav>;
}
export function Search({ url, filters, children, compact = false }) {
    const { t } = useTranslation();
    const form = useForm({ search: filters.search || '', ...filters });
    const fields = typeof children === 'function' ? children(form) : children;
    const filtered = Boolean(filters.category || (filters.status && filters.status !== 'active') || (filters.sort && filters.sort !== 'name'));
    return <form onSubmit={e => { e.preventDefault(); form.get(url, { preserveState: true }); }} className="my-6 flex flex-wrap items-end gap-3"><label className="min-w-0 flex-1 text-sm">{t('catalogui.search')}<input name="search" maxLength={100} className={`${inputClass} mt-2`} value={form.data.search} onChange={e => form.setData('search', e.target.value)} /></label>{compact ? <details className="catalog-filters" open={filtered || undefined}><summary>{t('work.filter_options')}</summary><div>{fields}</div></details> : fields}<button className={quietClass} disabled={form.processing}>{t('catalogui.filter')}</button></form>;
}
export function Empty() {
    const { t } = useTranslation();
    return <p className="my-8 rounded-xl border border-dashed border-stone-300 p-8 text-center text-stone-500">{t('catalogui.empty')}</p>;
}
export function Lifecycle({ record }) {
    const { t } = useTranslation();
    const dialog = useRef(null);
    const form = useForm({ lock_version: record.lock_version, archived: !record.archived });
    function submit(e) {
        e.preventDefault();
        form.transform(() => ({ lock_version: record.lock_version, archived: !record.archived })); form.post(record.lifecycle_url, { onSuccess: () => dialog.current?.close() });
    }
    return <><button type="button" className={quietClass} onClick={() => dialog.current.showModal()}>{t(record.archived ? 'catalogui.restore' : 'catalogui.archive')}</button><dialog ref={dialog} className="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-stone-300 p-6 backdrop:bg-stone-900/40" aria-labelledby={`confirm-${record.id}`}><form onSubmit={submit}><h2 id={`confirm-${record.id}`} className="text-xl font-semibold">{t('catalogui.confirm')}</h2><p className="my-4 break-words text-sm">{record.name} — {t('catalogui.archive_help')}</p><Errors errors={form.errors} /><div className="flex flex-wrap gap-3"><button disabled={form.processing} className={buttonClass}>{t(form.processing ? 'authui.working' : 'catalogui.confirm')}</button><button type="button" className={quietClass} onClick={() => dialog.current.close()}>{t('catalogui.cancel')}</button></div></form></dialog></>;
}

export function ProductPicture({ src, name }) {
    const { t } = useTranslation();
    const [failed, setFailed] = useState(false);
    useEffect(() => { setFailed(false); }, [src]);
    return src && !failed ? <img src={src} referrerPolicy="no-referrer" alt={name} className="h-full w-full object-contain" onError={() => setFailed(true)} /> : <span className="text-sm text-stone-500">{t('catalogui.no_image')}</span>;
}
