import { useEffect, useRef } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from '../hooks/useTranslation';

export default function MobileMenu({ children, id = 'portal-drawer' }) {
    const { t } = useTranslation();
    const dialog = useRef(null);
    const page = usePage();
    useEffect(()=>{dialog.current?.close();},[page.url]);
    return <div className="lg:hidden">
        <button className="market-action border border-stone-300" type="button" aria-haspopup="dialog" aria-controls={id} onClick={()=>dialog.current.showModal()}>
            <span aria-hidden="true">☰</span>{t('work.menu')}</button>
        <dialog ref={dialog} id={id} aria-label={t('work.menu')} className="site-menu">
            <button type="button" className="market-action mb-3 border" onClick={()=>dialog.current.close()}>{t('work.close_menu')}</button>
            {children}
        </dialog>
    </div>;
}
