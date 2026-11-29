import { Link } from '@inertiajs/react';
import { useState } from 'react';
import AccountLayout from '../../../Components/AccountLayout';
import { ActionForm,Field,Pager,inputClass,quietClass,money } from '../../../Components/Retail';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Returns({history,sale,reference,record,drawers,mode}) {
    const {t}=useTranslation();
    const Editor=record?'details':'section';
    const blank=()=>({line:sale?.lines[0]?.id || '',quantity:'',disposition:'pending',allocation:'',destination:'original'});
    const [items,setItems]=useState(record?.data.items || [blank()]);
    const update=(i,key,value)=>setItems(rows=>rows.map((r,n)=>n===i?{...r,...(key==='line'?{allocation:''}:{}),[key]:value}:r));
    const open=result=>location.assign('/shop/returns?return='+result.id+(result.replay?'&replayed=1':''));
    return <AccountLayout title="retail.returns"><div className="min-w-0 space-y-5 wrap-anywhere [&_fieldset]:min-w-0 [&_select]:max-w-full">
        {record?.status==='posted' && new URLSearchParams(location.search).has('replayed') && <p role="status">{t('retail.refund_replayed')}</p>}
        {!sale && <form action="/shop/returns"><Field label="retail.reference" name="reference" defaultValue={reference || ''} required/><button className={quietClass}>{t('retail.find_sale')}</button></form>}
        {reference && !sale && <p role="status">{t('retail.no_sale')}</p>}
        {sale && <section className="space-y-3"><h2 className="text-xl font-semibold">{t('retail.receipt')} · {sale.reference}</h2><p>{t('retail.mode_'+mode)}</p>
            {record && <><div className="space-y-1 rounded-xl bg-[#e9f0e4] p-4"><h3 className="font-semibold">{t('retail.return_'+record.status)} · {money(record.refund)} ETB</h3>
                <p>{t('retail.requester')} · {record.requester}</p>{record.approver && <p>{t('retail.approver')} · {record.approver}</p>}</div><p>{t('retail.tax')} · {money(record.tax)} ETB</p><p>{t('retail.funding_drawer')} · {record.refund===0?t('retail.zero_drawer'):record.funding ? record.funding.name+(record.funding.closed_at?' · '+t('retail.closed'):''):t('retail.funding')}</p><p>{record.data.reason} · {record.data.evidence}</p>
            {record.data.items.map((row,i)=><p key={i}>{sale.lines.find(l=>l.id==row.line)?.description} · {row.quantity} · {t('retail.'+row.disposition)}</p>)}
            {['approve','post'].map(action=>record[action] && <ActionForm key={action} path={'/shop/returns/'+action+'/'+record.id} fixed={{version:record.version}} label={'retail.'+action+'_return'} after={open}/>)}</>}
            {(!record || record.edit) && <Editor {...(record?{open:record.status==='inspection'}:{})}>{record && <summary className="min-h-11 py-2 underline">{t('retail.edit_request')}</summary>}<ActionForm path={'/shop/returns/'+(record?'edit/'+record.id:'request/'+sale.id)} fixed={{items,version:record?.version}} label="retail.save_request" after={open}>
                {items.map((row,i)=>{const line=sale.lines.find(l=>l.id==row.line);return <fieldset key={i} className="space-y-2 border-b pb-3">
                    <label>{t('catalogui.products')}<select className={inputClass} value={row.line} onChange={e=>update(i,'line',e.target.value)}>{sale.lines.map(l=><option key={l.id} value={l.id}>{l.description}</option>)}</select></label>
                    <p>{t('retail.returnable')} · {(line?.remaining_milli || 0)/1000} {line?.unit_snapshot}</p>
                    <Field label="inventory.quantity" inputMode="decimal" value={row.quantity} onChange={e=>update(i,'quantity',e.target.value)} required/>
                    <label>{t('retail.disposition')}<select className={inputClass} value={row.disposition} onChange={e=>update(i,'disposition',e.target.value)}>{['pending','resellable','nonresellable'].map(k=><option key={k} value={k}>{t('retail.'+k)}</option>)}</select></label>
                    <label>{t('retail.attribution')}<select className={inputClass} value={row.allocation || ''} onChange={e=>update(i,'allocation',e.target.value)}><option value="">{t('retail.fungible')}</option>{line?.allocations.map(a=><option key={a.id} value={a.id}>#{a.inventory_batch_item_id}</option>)}</select></label>
                    {row.disposition==='resellable' && <label>{t('retail.destination')}<select className={inputClass} value={row.destination || 'original'} onChange={e=>update(i,'destination',e.target.value)}>{['original','linked'].map(k=><option key={k} value={k}>{t('retail.'+k)}</option>)}</select></label>}
                    {items.length>1 && <button type="button" className={quietClass} onClick={()=>setItems(items.filter((_,n)=>n!==i))}>{t('catalogui.remove')}</button>}
                </fieldset>})}
                <button className={quietClass} type="button" onClick={()=>setItems([...items,blank()])}>{t('retail.add_line')}</button>
                <Field label="retail.reason" name="reason" defaultValue={record?.data.reason} required maxLength={300}/>
                <Field label="retail.evidence" name="evidence" defaultValue={record?.data.evidence} required maxLength={400}/>
                <label>{t('retail.funding_drawer')}<select name="session" className={inputClass} defaultValue={record?.data.session || ''}><option value="">{t('retail.zero_drawer')}</option>{drawers.map(d=><option key={d.id} value={d.id}>{d.name}</option>)}</select></label>
            </ActionForm></Editor>}
        </section>}
        {sale && <Link className={quietClass} href="/shop/returns">{t('retail.find_sale')}</Link>}
        {history.data.map(r=><Link key={r.id} className="block min-h-11 underline" href={'/shop/returns?return='+r.id}>#{r.id} · {t('retail.return_'+r.status)} · {money(r.refund_minor)} ETB</Link>)}<Pager page={history}/>
    </div></AccountLayout>;
}
