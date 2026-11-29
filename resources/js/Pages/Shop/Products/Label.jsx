import { Head, Link } from '@inertiajs/react';
import { QRCodeSVG } from 'qrcode.react';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Label({ name, url, back }) {
    const { t } = useTranslation();
    return <main className="mx-auto max-w-lg p-4 print:m-0 print:p-0">
        <Head title={t('directory.print')} />
        <style media="print">{'body { background: white; }'}</style>
        <nav className="mb-5 flex flex-wrap items-center justify-between gap-3 print:hidden">
            <Link className="inline-flex min-h-11 items-center underline" href={back}>{t('catalogui.product_details')}</Link>
            <button className="min-h-11 rounded-lg bg-emerald-900 px-4 text-white" onClick={() => window.print()}>{t('directory.print')}</button>
        </nav>
        <article aria-label={t('directory.print')} className="box-border w-[62mm] max-w-full break-inside-avoid border border-black bg-white p-[3mm] text-center text-black">
            <h1 className="wrap-anywhere text-base font-bold">{name}</h1>
            <QRCodeSVG value={url} size={172} level="M" marginSize={4} className="mx-auto h-auto max-w-full" />
            <p className="break-all text-left text-[9pt] leading-tight">{url}</p>
        </article>
    </main>;
}
