import { useState } from 'react';
import AccountLayout from '../../../Components/AccountLayout';
import { ActionForm } from '../../../Components/Retail';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Settings({selected,staff}) {
    const {t}=useTranslation();
    const [mode,setMode]=useState(selected.mode),[ids,setIds]=useState(selected.staff),[saved,setSaved]=useState(false);
    return <AccountLayout title="retail.approval_settings"><ActionForm path="/shop/settings/returns" label="adminui.save" fixed={{mode,staff:ids}} after={()=>setSaved(true)}>
        <fieldset onChange={()=>setSaved(false)}><legend>{t('retail.approval_settings')}</legend>{['two','one'].map(m=><label key={m} className="flex min-h-12 items-center gap-2"><input type="radio" name="mode" checked={mode===m} onChange={()=>setMode(m)}/>{t('retail.mode_'+m)}</label>)}</fieldset>
        {mode==='one' && <fieldset><legend>{t('retail.grants')}</legend><p>{t('retail.owner_default')}</p>{staff.map(s=><label key={s.id} className="flex min-h-12 items-center gap-2"><input type="checkbox" checked={ids.includes(s.id)} onChange={e=>{setSaved(false);setIds(e.target.checked?[...ids,s.id]:ids.filter(i=>i!==s.id))}}/>{s.name}</label>)}</fieldset>}
    </ActionForm>{saved && <p role="status">{t('retail.saved')}</p>}</AccountLayout>;
}
