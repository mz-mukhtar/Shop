import { Head, Link } from '@inertiajs/react';
import { QRCodeSVG } from 'qrcode.react';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Label({ name, shop, url, back }) {
    const { t } = useTranslation();
    return <main className="label-preview"><Head title={t('directory.print')}/>
        <style>{`
            .label-preview { max-width: 44rem; margin: auto; padding: 1rem; }
            .shelf-label { box-sizing: border-box; width: 62mm; padding: 3mm; border: .25mm solid #222; background: white; color: black; overflow-wrap:anywhere; break-inside:avoid; text-align:center; }
            .shelf-label svg { display:block; height:34mm; width:34mm; margin:1mm auto; }
            .shelf-label h1 { font-size:12pt; font-weight:600; line-height:1.2; }
            .shelf-label p { font-size:9pt; line-height:1.3; }
            @media print {
                @page { size:A4 portrait; margin:12mm; }
                html, body, #app { background:white !important; margin:0; padding:0; min-height:0; }
                .label-preview { padding:0; margin:0; }
                .label-controls { display:none!important; }
            }
        `}</style>
        <header className="label-controls mb-4 space-y-2"><nav className="flex flex-wrap gap-3"><Link className="market-action border" href={back}>{t('catalogui.product_details')}</Link>
            <button className="market-action bg-emerald-950 text-white" onClick={()=>window.print()}>{t('directory.print')}</button></nav><p>{t('work.actual')}</p></header>
        <article className="shelf-label"><p>{shop}</p><h1>{name}</h1><QRCodeSVG value={url} size={160} level="M" marginSize={4}/>
            <p>{t('work.scan')}</p><p className="mt-1 break-all">{url}</p></article>
    </main>;
}
