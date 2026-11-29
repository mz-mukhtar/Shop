import { Link } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { Pager,quietClass,money } from '../../../Components/Retail';
import { Dates } from './Expenses';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Reports({period,records,totals,units,legacy,canExport,canStock}) {
    const {t}=useTranslation();
    const metric=([key,value])=><div key={key} className="rounded-lg border p-3"><dt>{t('retail.'+key)}</dt><dd className="font-semibold">{key==='bridge_cost4'?(value/10000).toFixed(4):money(value)} ETB</dd></div>;
    const primary=['net_sales','cash_after_refunds','gross_profit'];
    return <AccountLayout title="retail.reports"><div className="space-y-5 wrap-anywhere"><h2 className="text-xl font-semibold">{!location.search?t('retail.today'):period.from+' – '+period.to}</h2>
        <dl className="grid gap-2 sm:grid-cols-3">{Object.entries(totals).filter(([k])=>primary.includes(k)).map(metric)}</dl>
        <p>{t('retail.report_cutoff')} · {period.at} (Addis Ababa)</p><Dates period={period} path="/shop/reports"/>
        {Object.keys(totals).length>0 && <dl className="grid gap-2 sm:grid-cols-2">{Object.entries(totals).filter(([k])=>!primary.includes(k)).map(metric)}</dl>}
        <p>{t('retail.adjustments_pending')}</p>{legacy && <p role="status">{t('retail.legacy_excluded')}</p>}
        {!!units.length && <section><h2 className="font-semibold">{t('retail.stock_now')}</h2>{units.map(u=><p key={u.unit}>{u.unit} · {t('retail.on_hand')} {u.on_hand/1000} · {t('retail.available')} {u.available/1000}{u.value_cost4!=null && ' · '+(u.value_cost4/10000).toFixed(4)+' ETB'}</p>)}{canStock && <Link className={quietClass} href="/shop/inventory">{t('inventory.title')}</Link>}</section>}
        {records?.data.map(r=><article className="border-b py-2" key={r.kind+r.id}>{r.url?<Link className="underline" href={r.url}>{r.label || '#'+r.id}</Link>:<span>{r.label || '#'+r.id}</span>} · {t('retail.event_'+r.kind)} · {money(r.amount)} ETB<p className="text-sm">{r.moment} UTC</p></article>)}<Pager page={records}/>
        {canExport && <a className={quietClass} href={'/shop/reports/export?'+new URLSearchParams({from:period.from,to:period.to,snapshot:period.snapshot})}>{t('retail.export')}</a>}
    </div></AccountLayout>;
}
