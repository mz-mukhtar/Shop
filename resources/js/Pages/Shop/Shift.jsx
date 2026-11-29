import { Link } from '@inertiajs/react';
import AccountLayout from '../../Components/AccountLayout';
import { money } from '../../Components/Retail';
import { useTranslation } from '../../hooks/useTranslation';

export default function Shift({open,canOpen,freeTill,canClose,canSell,expired,history,retained,receipts}) {
    const {t}=useTranslation();
    return <AccountLayout title="work.shift" wide><section className="shift-status space-y-3">
        <h2 className="text-2xl font-semibold">{t(open?'retail.opened':'retail.closed')}</h2>
        {expired && <p>{t('owner.read_only')}</p>}
        {!open && canOpen && !freeTill && <p>{t('work.no_till')}</p>}
        {retained!==null && <p>{t('retail.retained')} · {money(retained)} ETB</p>}
        <div className="flex flex-wrap gap-2">{((open && canSell) || (!open && canOpen && freeTill)) && <Link className="market-action bg-emerald-950 text-white" href="/shop/sales">{t(open?'work.resume':'retail.open')}</Link>}
        {open && canClose && <Link href="/shop/sales#my-drawer" className="market-action border">{t('retail.close')}</Link>}</div>
    </section>{history && <section className="mt-5"><h2 className="market-heading">{t('work.recent')}</h2>
        {receipts.length?receipts.map(s=><Link key={s.id} className="task-tile mt-2" href={'/shop/sales/'+s.id}>{s.reference_no} · {money(s.total_minor)} ETB</Link>):<p>{t('work.no_receipts')}</p>}</section>}</AccountLayout>;
}
