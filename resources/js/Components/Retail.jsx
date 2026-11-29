import { Link, router } from '@inertiajs/react';
import { useMoneyRecovery } from './MoneyRecovery';
import { useRef, useState } from 'react';
import { useTranslation } from '../hooks/useTranslation';
import { buttonClass, quietClass, inputClass } from './Catalog';

export { buttonClass, quietClass, inputClass };
export const money = cents => (Number(cents) / 100).toFixed(2);
export async function send(path, data, method = 'POST') {
    const csrf = decodeURIComponent(document.cookie.split('; ').find(cookie=>cookie.startsWith('XSRF-TOKEN='))?.slice(11) || '');
    const response = await fetch(path, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf }, body: JSON.stringify(data) });
    const body = await response.json();
    if (!response.ok) {
        const first = Object.values(body.errors || {}).flat()[0] || body.message;
        const error = new Error(first && /^(retail|inventory|adminui|catalogui)\./.test(first) ? first : response.status === 403 ? 'retail.denied' : 'retail.invalid');
        error.status = response.status;
        throw error;
    }
    return body;
}
export function Pager({ page }) {
    const { t } = useTranslation();
    return <nav className="flex flex-wrap gap-4">{page?.prev_page_url && <Link className={quietClass} href={page.prev_page_url}>{t('catalogui.previous')}</Link>}{page?.next_page_url && <Link className={quietClass} href={page.next_page_url}>{t('catalogui.next')}</Link>}</nav>;
}
export function ActionForm({ path, label, children, fixed = {}, method = 'POST', after, className = '', recoverable = false }) {
    const { t } = useTranslation();
    const [error,setError] = useState(''), [busy,setBusy] = useState(false);
    const recovery = useMoneyRecovery();
    const key = useRef(null), running = useRef(false), message = useRef(null);
    async function submit(event) {
        event.preventDefault();
        if (running.current) return;
        running.current = true;
        const form = event.currentTarget, data = Object.fromEntries(new FormData(form));
        key.current ??= crypto.randomUUID();
        setBusy(true); setError('');
        try {
            if (recoverable) {
                if (await recovery.submit(path, { ...data, ...fixed }, label)) form.reset();
                return;
            }
            const result = await send(path, { ...data, ...fixed, operation_key: key.current }, method);
            key.current = null; form.reset();
            if (after) after(result); else router.reload();
        } catch (e) {
            setError(e.status ? e.message : 'retail.uncertain');
            requestAnimationFrame(() => message.current?.focus());
        } finally { running.current = false; setBusy(false); }
    }
    return <form className={'space-y-3 rounded-xl border border-stone-200 p-4 ' + className} onSubmit={submit}>
        {children}{error && <p tabIndex={-1} ref={message} role="alert">{t(error)}</p>}
        <button disabled={busy || (recoverable && recovery.blocked)} className={buttonClass}>{t(busy ? 'authui.working' : label)}</button>
    </form>;
}
export function Field({ label, ...props }) {
    const { t } = useTranslation();
    return <label className="block text-sm font-medium">{t(label)}<input className={inputClass} {...props} /></label>;
}
