import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { useTranslation } from '../hooks/useTranslation';

export default function AccountLayout({ title, children, wide = false }) {
    const { t, locale, changeLocale } = useTranslation();
    const { accountRoutes, status, navigation = [], account, workspace, errors = {}, operationRetryAfter } = usePage().props;
    const drawer = useRef(null);
    const failure = useRef(null);
    const operation = errors.operation ?? Object.values(errors).find(error => error && typeof error === 'object' && error.operation)?.operation;
    const page = usePage();
    useEffect(() => { drawer.current?.close(); }, [page.url]);
    useEffect(() => { document.documentElement.lang = locale; }, [locale]);
    useEffect(() => { if (operation) failure.current?.focus(); }, [operation, page.url, operationRetryAfter]);
    const operationError = operation && <div ref={failure} role="alert" tabIndex={-1} className="mb-5 break-words rounded-lg bg-red-50 p-4 text-sm text-red-800 focus:outline-2 focus:outline-offset-2 focus:outline-red-700"><p>{t(operation)}</p>{operationRetryAfter && <p className="mt-2">{t('authui.retry_after', { seconds: operationRetryAfter })}</p>}</div>;
    if (workspace) {
        const links = <nav aria-label={t('adminui.navigation')} className="flex flex-col gap-1">{navigation.map(link => <Link key={link.url} href={link.url} aria-current={page.url.split('?')[0] === new URL(link.url, 'http://localhost').pathname ? 'page' : undefined} className="rounded-lg px-3 py-3 text-sm font-medium text-emerald-950 hover:bg-emerald-100 aria-[current=page]:bg-emerald-100">{t(link.label)}</Link>)}</nav>;
        return <div className="min-h-screen bg-stone-50 text-stone-900">
            <Head title={t(title)} />
            <a href="#main-content" className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:bg-white focus:p-4">{t('catalogui.skip')}</a>
            <aside className="fixed inset-y-0 left-0 hidden w-60 flex-col border-r border-stone-200 bg-white p-5 lg:flex"><Link href={accountRoutes.home} className="mb-8 text-xl font-semibold text-emerald-950">EthioNext Shop</Link><p className="mb-5 break-words text-sm text-stone-500">{workspace.name}</p>{links}<Link href={accountRoutes.home} className="mt-auto pt-8 text-sm text-emerald-800 underline">{t('authui.directory')}</Link></aside>
            <div className="min-w-0 lg:ml-60"><header className="border-b border-stone-200 bg-white px-4 py-4 sm:px-8"><div className="flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-3"><button type="button" aria-haspopup="dialog" aria-controls="portal-drawer" onClick={() => drawer.current.showModal()} className="rounded-lg border border-stone-300 px-3 py-2 focus:outline-2 focus:outline-emerald-700 lg:hidden">{t('catalogui.menu')}</button><span className="break-words text-sm font-medium">{workspace.name}</span></div><label className="flex items-center gap-2 text-sm">{t('switcher.label')}<select aria-label={t('home.language')} value={locale} onChange={e => changeLocale(e.target.value)} className="max-w-36 rounded-lg border border-stone-300 bg-white p-2"><option value="en">English</option><option value="am">አማርኛ</option><option value="om">Afaan Oromo</option></select></label></div><nav aria-label={t('authui.account')} className="mt-3 flex flex-wrap items-center gap-4 text-sm"><span className="break-all text-stone-500">{account?.name}</span><Link href={accountRoutes.account} className="text-emerald-900 underline">{t('authui.account')}</Link><Link href={accountRoutes.logout} method="post" as="button" className="text-emerald-900 underline">{t('authui.logout')}</Link></nav></header>
            <main id="main-content" className="mx-auto min-w-0 max-w-7xl px-4 py-8 sm:px-8"><div className="mb-6 text-sm text-stone-500">{t('adminui.portal')} / {t(title)}</div><section className="min-w-0 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-7"><h1 className="mb-6 text-2xl font-semibold tracking-tight text-emerald-950">{t(title)}</h1>{!operation && status && <p role="status" className="mb-5 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">{t(status)}</p>}{operationError}{children}</section></main></div>
            <dialog id="portal-drawer" ref={drawer} aria-label={t('adminui.navigation')} className="fixed inset-y-0 left-0 m-0 h-dvh max-h-dvh w-72 max-w-[calc(100%-2rem)] border-r border-stone-300 bg-white p-5 backdrop:bg-stone-900/40"><div className="mb-6 flex items-center justify-between gap-2"><span className="font-semibold">EthioNext Shop</span><button type="button" onClick={() => drawer.current.close()} className="rounded border px-3 py-2">{t('catalogui.close')}</button></div>{links}</dialog>
        </div>;
    }
    return <div className="min-h-screen bg-stone-50 text-stone-900">
        <Head title={t(title)} />
        <header className="border-b border-stone-200 bg-white"><div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-4 px-5 py-5">
            <Link href={accountRoutes.home} className="text-xl font-semibold text-emerald-950">EthioNext Shop</Link>
            <label className="flex items-center gap-2 text-sm">{t('switcher.label')}<select aria-label={t('home.language')} value={locale} onChange={e => changeLocale(e.target.value)} className="rounded-lg border border-stone-300 bg-white p-2"><option value="en">English</option><option value="am">አማርኛ</option><option value="om">Afaan Oromo</option></select></label>
        </div>{account && <nav aria-label={t('adminui.navigation')} className="mx-auto flex max-w-5xl flex-wrap gap-4 px-5 pb-4 text-sm text-emerald-900">{navigation.map(link => <Link key={link.url} href={link.url} className="underline">{t(link.label)}</Link>)}<Link href={accountRoutes.account} className="underline">{t('authui.account')}</Link><Link href={accountRoutes.logout} method="post" as="button" className="underline">{t('authui.logout')}</Link></nav>}</header>
        <main className={`mx-auto ${wide ? 'max-w-5xl' : 'max-w-lg'} px-5 py-10 sm:py-16`}><section className="min-w-0 rounded-2xl border border-stone-200 bg-white p-6 shadow-sm sm:p-8"><h1 className="mb-6 text-2xl font-semibold tracking-tight text-emerald-950">{t(title)}</h1>
            {!operation && status && <p role="status" className="mb-5 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">{t(status)}</p>}
            {operationError}
            {children}
        </section><Link href={accountRoutes.home} className="mt-6 inline-block text-sm text-emerald-800 underline">{t('authui.directory')}</Link></main>
    </div>;
}

export function Field({ name, label, error, type = 'text', ...props }) {
    const { t } = useTranslation();
    return <div><label htmlFor={name} className="mb-2 block text-sm font-medium">{t(label)}</label><input id={name} name={name} type={type} aria-invalid={!!error} aria-describedby={error ? `${name}-error` : undefined} className="w-full min-w-0 rounded-lg border border-stone-300 px-3 py-2.5 focus:outline-2 focus:outline-offset-2 focus:outline-emerald-700" {...props} />{error && <p id={`${name}-error`} role="alert" className="mt-2 text-sm text-red-700">{t(error.startsWith('authui.') || error.startsWith('catalogui.') ? error : 'authui.invalid_input')}</p>}</div>;
}

export function Submit({ processing, label }) {
    const { t } = useTranslation();
    return <button type="submit" disabled={processing} className="w-full rounded-lg bg-emerald-900 px-4 py-3 text-sm font-semibold text-white hover:bg-emerald-800 focus:outline-2 focus:outline-offset-2 focus:outline-emerald-700 disabled:opacity-50">{t(processing ? 'authui.working' : label)}</button>;
}
