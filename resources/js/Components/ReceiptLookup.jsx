import { useEffect, useState } from 'react';
import { inputClass, quietClass } from './Catalog';
import { useTranslation } from '../hooks/useTranslation';

export default function ReceiptLookup({ endpoint, name, label, value, selected, onSelect, error, scanner = false }) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);
    const [retry, setRetry] = useState(0);
    const [result, setResult] = useState({ items: [], loading: true });
    useEffect(() => {
        const abort = new AbortController();
        setResult({ items: [], loading: true });
        const timer = setTimeout(async () => {
            const url = new URL(endpoint);
            url.search = new URLSearchParams({ q: query, page });
            try {
                const response = await fetch(url, { signal: abort.signal, headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (!abort.signal.aborted) setResult(data);
            } catch {
                if (!abort.signal.aborted) setResult({ items: [], failed: true });
            }
        }, 180);
        return () => { abort.abort(); clearTimeout(timer); };
    }, [endpoint, query, page, retry]);
    const choices = selected && !result.items.some(item => item.id === selected.id) ? [selected, ...result.items] : result.items;
    return <div className="min-w-0 space-y-2">
        <label className="block text-sm font-medium">{t('catalogui.search')} · {t(label)}
            <input type="search" maxLength={100} name={name + '_query'} onKeyDown={async event => {
                if (!scanner || event.key !== 'Enter' || !query.trim()) return;
                event.preventDefault();
                const input = event.currentTarget, term = query.trim();
                try {
                    const url = new URL(endpoint); url.search = new URLSearchParams({q: term, exact: '1'});
                    const response = await fetch(url,{headers:{Accept:'application/json'}});
                    if (!response.ok) throw new Error();
                    const data = await response.json();
                    if (input.value.trim() !== term) return;
                    if (data.items.length === 1) { onSelect(data.items[0]); setQuery(''); }
                } catch { setResult({items:[],failed:true}); }
            }} className={inputClass} value={query} onChange={e => { setPage(1); setQuery(e.target.value); }} /></label>
        <label className="block text-sm font-medium">{t(label)}
            <select required name={name} aria-invalid={!!error} className={inputClass} value={value}
                onChange={e => onSelect(choices.find(item => item.id === Number(e.target.value)) ?? null)}>
                <option value="">{t('inventory.select')}</option>
                {choices.map(item => <option key={item.id} value={item.id}>{item.name}{item.sku && ' · ' + item.sku}</option>)}
            </select></label>
        {error && <p className="text-sm text-red-800">{t(error)}</p>}
        {selected?.archived_at && <p className="text-sm text-amber-900">{t('inventory.replace_archived')}</p>}
        <div role="status" className="text-sm">{result.loading ? t('authui.working') : result.failed ? t('inventory.lookup_error') : !result.items.length && t('catalogui.empty')}</div>
        <div className="flex gap-2">
            {result.failed && <button type="button" className={quietClass} onClick={() => setRetry(retry + 1)}>{t('catalogui.search')}</button>}
            {page > 1 && <button type="button" className={quietClass} onClick={() => setPage(page - 1)}>{t('catalogui.previous')}</button>}
            {result.more && <button type="button" className={quietClass} onClick={() => setPage(page + 1)}>{t('catalogui.next')}</button>}
        </div>
    </div>;
}
