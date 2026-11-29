import MoneyRecovery from '../../../Components/MoneyRecovery';
import AccountLayout from '../../../Components/AccountLayout';
import { ActionForm,Field,Pager,quietClass,money } from '../../../Components/Retail';
import { useTranslation } from '../../../hooks/useTranslation';

export function Dates({period,path}) {
    const {t}=useTranslation();
    return <form action={path} className="flex flex-wrap items-end gap-2"><Field label="retail.from" type="date" name="from" defaultValue={period.from} required/><Field label="retail.to" type="date" name="to" defaultValue={period.to} required/><button className={quietClass}>{t('retail.apply')}</button><a className={quietClass} href={path}>{t('retail.today')}</a></form>;
}
export default function Expenses({scopeKey,period,today,records,canRecord,canReverse}) {
    const {t}=useTranslation();
    return <AccountLayout title="retail.expenses"><MoneyRecovery key={scopeKey} scope={scopeKey} area="expense"><div className="space-y-5">
        {canRecord && <ActionForm recoverable path="/shop/expenses" label="retail.record_expense"><Field label="retail.expense_title" name="title" required maxLength={120}/><Field label="retail.amount" name="amount" inputMode="decimal" required/><Field label="retail.reason" name="reason" required maxLength={240}/><Field label="retail.business_date" type="date" name="date" defaultValue={today} max={today} required/></ActionForm>}
        <Dates period={period} path="/shop/expenses"/>
        {records.data.map(r=><article key={r.id} className="space-y-1 border-b pb-3 wrap-anywhere"><h2 className="font-semibold">{r.title} · {r.reversal_of?'−':''}{money(r.amount_minor)} ETB</h2><p>#{r.id} · {r.expense_date} · {r.notes}</p>
            {r.reversal_of && <p>{t('retail.reversal')} #{r.reversal_of}</p>}{r.reversed_by && <p>{t('retail.reversed')} #{r.reversed_by}</p>}
            {canReverse && !r.reversal_of && !r.reversed_by && <details><summary className="min-h-11">{t('retail.reverse')}</summary><ActionForm recoverable path={'/shop/expenses/'+r.id} label="retail.reverse"><Field name="reason" label="retail.reason" required/></ActionForm></details>}</article>)}
        {!records.data.length && <p>{t('catalogui.empty')}</p>}<Pager page={records}/>
    </div></MoneyRecovery></AccountLayout>;
}
