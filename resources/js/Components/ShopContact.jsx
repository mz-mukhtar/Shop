import { useRef, useState } from 'react';
import { useTranslation } from '../hooks/useTranslation';
import { primary, secondary } from './Storefront';

export default function ShopContact({ shop, product }) {
    const { t, locale } = useTranslation();
    const [feedback, setFeedback] = useState(null);
    const field = useRef(null);
    const message = t(product ? 'work.item_sms' : 'work.shop_sms', {shop:shop.name, product:product?.name});
    async function copy() {
        try { await navigator.clipboard.writeText(message); setFeedback('work.copied'); }
        catch { setFeedback('work.manual_copy'); requestAnimationFrame(()=>field.current?.select()); }
    }
    if (!shop.phone) return <p className="text-sm text-stone-600">{t('work.no_phone')}</p>;
    return <div className="flex flex-wrap items-center gap-2">
        <a href={'tel:'+shop.phone} className={primary}>{t('home.call')}</a>
        <a href={'sms:'+shop.phone+'?body='+encodeURIComponent(message)} className={secondary}>{t('work.text')}</a>
        <button type="button" className="workspace-tab underline" onClick={copy}>{t('work.copy_msg')}</button>
        <a href={'sms:'+shop.phone} className="workspace-tab underline">{t('work.sms_only')}</a>
        {feedback && <p role="status">{t(feedback)}</p>}{feedback==='work.manual_copy' && <textarea key={locale} ref={field} className="market-input" readOnly aria-label={t('work.copy_msg')} value={message}/>}
    </div>;
}
