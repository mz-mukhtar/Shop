import { router } from '@inertiajs/react';
import { createContext, useContext, useRef, useState } from 'react';
import { useTranslation } from '../hooks/useTranslation';
import { buttonClass } from './Catalog';
import { send } from './Retail';

const Recovery = createContext(null);
export const useMoneyRecovery = () => useContext(Recovery);

export default function MoneyRecovery({ scope, area, children }) {
    const { t } = useTranslation();
    const prefix = 'shop-money:' + scope + ':' + area + ':';
    const [pending, setPending] = useState(() => Object.keys(sessionStorage)
        .filter(key => key.startsWith(prefix)).map(key => JSON.parse(sessionStorage.getItem(key))));
    const [notice, setNotice] = useState('');
    const running = useRef(false);

    function forget(attempt) {
        sessionStorage.removeItem(prefix + attempt.key);
        setPending(current => current.filter(item => item.key !== attempt.key));
    }

    async function finish(attempt) {
        try {
            const result = await send(attempt.path, { ticket: attempt.ticket });
            forget(attempt);
            setNotice(t(attempt.label) + ' · ' + t('retail.money_recorded') + ' #' + result.operation_id);
            router.reload();
            return true;
        } catch (error) {
            if ([400,403,404,409,422].includes(error.status)) {
                forget(attempt);
                setNotice(t(error.message));
            } else {
                setNotice(t('retail.money_uncertain'));
            }
            return false;
        }
    }

    async function submit(path, data, label) {
        if (running.current || pending.length) return false;
        running.current = true;
        try {
            const key = crypto.randomUUID();
            const { ticket } = await send(path, { ...data, operation_key: key, prepare: true });
            const attempt = { path, key, ticket, label };
            sessionStorage.setItem(prefix + key, JSON.stringify(attempt));
            setPending(current => [...current, attempt]);
            return await finish(attempt);
        } finally {
            running.current = false;
        }
    }

    async function recover(attempt) {
        if (running.current) return;
        running.current = true;
        try { await finish(attempt); } finally { running.current = false; }
    }

    return <Recovery.Provider value={{ submit, blocked: pending.length > 0 }}>
        {notice && <p role="status" className="rounded-lg border p-3">{notice}</p>}
        {pending.map(attempt => <section key={attempt.key} className="rounded-lg border border-amber-400 p-3">
            <strong>{t(attempt.label)}</strong><p>{t('retail.money_uncertain')}</p>
            <button className={buttonClass} onClick={() => recover(attempt)}>{t('retail.check_submission')}</button>
        </section>)}
        {children}
    </Recovery.Provider>;
}
