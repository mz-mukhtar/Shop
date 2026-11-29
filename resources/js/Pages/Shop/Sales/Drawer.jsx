import AccountLayout from '../../../Components/AccountLayout';
import { money,Pager } from '../../../Components/Retail';
import { useTranslation } from '../../../hooks/useTranslation';

const labels={opening:'float',sale:'event_sale',refund:'event_refund','cash.in':'in','cash.out':'out'};
export default function Drawer({till,expected,counted,variance,entries}) {
    const {t}=useTranslation();
    return <AccountLayout title="retail.drawer_entries"><div className="space-y-3 wrap-anywhere"><h2 className="text-xl font-semibold">{till}</h2>
        <p>{t('retail.expected')} · {money(expected)} ETB</p>
        {counted!=null && <p>{t('retail.counted')} · {money(counted)} ETB · {t('retail.variance')} · {variance > 0 && '+'}{money(variance)} ETB</p>}
        {entries.data.map(e=><article className="border-t py-2" key={e.id}><h3>{t('retail.'+labels[e.kind])} · {money(e.amount_minor)} ETB</h3><p>{e.actor} · {e.posted_at} UTC</p>{e.reason && <p>{e.reason}</p>}</article>)}<Pager page={entries}/>
    </div></AccountLayout>;
}
