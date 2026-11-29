import { Link } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { money, quietClass } from '../../../Components/Retail';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Receipt({sale, lines, payment, canReturn, children}) {
    const {t}=useTranslation();
    return <AccountLayout title="retail.receipt"><article id="cash-receipt" className="space-y-3 wrap-anywhere">
        <style media="print">{'body * {visibility:hidden} #cash-receipt, #cash-receipt * {visibility:visible} #cash-receipt {position:absolute;inset:0 auto auto 0;width:100%} #cash-receipt nav {display:none}'}</style>
        <h2 className="text-xl font-semibold">{sale.reference_no}</h2><p>{sale.sold_at}</p>
        {new URLSearchParams(location.search).has('replayed') && <p role="status">{t('retail.replayed')}</p>}
        {lines.map((l,i)=><p key={i}>{l.description} · {Number(l.qty_milli)/1000} {l.unit_snapshot} × {money(l.unit_price_minor)} = {money(l.line_total_minor)} ETB</p>)}
        {[['tax',sale.tax_amount_minor],['due',sale.total_minor],['tender',payment.tender_minor],['retained',payment.retained_minor],['change',payment.change_minor]].map(([key,value])=><p key={key}>{t('retail.'+key)} · {money(value)} ETB</p>)}
        <nav className="flex flex-wrap gap-2"><button className={quietClass} onClick={()=>window.print()}>{t('retail.print')}</button><Link className={quietClass} href="/shop/sales">{t('retail.sales')}</Link>{canReturn && <Link className={quietClass} href={'/shop/returns?reference='+encodeURIComponent(sale.reference_no)}>{t('retail.returns')}</Link>}{children}</nav>
    </article></AccountLayout>;
}
