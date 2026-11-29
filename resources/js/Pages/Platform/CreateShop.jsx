import { useState } from 'react';
import AccountLayout, { Field, Submit } from '../../Components/AccountLayout';
import { Errors, Password, PlanFields, PlanReadiness, useAdminForm } from '../../Components/Administration';
import { useTranslation } from '../../hooks/useTranslation';

const steps = ['adminui.shop_details','adminui.invitation','adminui.plan','work.confirm'];
export default function CreateShop({ plans, operationKey }) {
    const { t } = useTranslation();
    const [step,setStep] = useState(0);
    const form = useAdminForm({ operation_key:operationKey, name:'', address:'', owner_name:'', owner_email:'', plan_id:'', ends_at:'' });
    function submit(event) {
        event.preventDefault();
        if (step < 3) { setStep(step+1); return; }
        form.post('/platform/shops', { onError:errors => {
            if (errors.name || errors.address) setStep(0);
            else if (errors.owner_name || errors.owner_email) setStep(1);
            else if (errors.plan_id || errors.ends_at) setStep(2);
        }, onFinish:()=>form.reset('current_password') });
    }
    const field = (name,label,type='text',required=true) => <Field key={name} name={name} label={label} type={type} required={required} value={form.data[name]} error={form.errors[name]} onChange={e=>form.setData(name,e.target.value)}/>;
    return <AccountLayout title="adminui.create_shop"><PlanReadiness plans={plans}/>
        <form onSubmit={submit} className="max-w-2xl space-y-4"><h2 aria-live="polite" className="text-xl font-semibold">{step+1} / 4 · {t(steps[step])}</h2><Errors form={form}/>
            {step===0 && <>{field('name','adminui.shop_name')}{field('address','adminui.address','text',false)}</>}
            {step===1 && <>{field('owner_name','adminui.owner_name')}{field('owner_email','adminui.owner_email','email')}</>}
            {step===2 && <PlanFields form={form} plans={plans}/>}
            {step===3 && <><dl className="task-tile space-y-2">{[['adminui.shop_name',form.data.name],['adminui.owner_email',form.data.owner_email],['adminui.plan',plans.find(p=>String(p.id)===String(form.data.plan_id))?.name]].map(([k,v])=><div key={k}><dt>{t(k)}</dt><dd className="wrap-anywhere font-semibold">{v}</dd></div>)}</dl><p>{t('work.after_invite')}</p><Password form={form}/></>}
            <div className="flex items-center gap-3">{step>0 && <button type="button" disabled={form.processing} className="market-action border" onClick={()=>{form.reset('current_password');setStep(step-1);}}>{t('work.back')}</button>}
            <Submit processing={form.processing} label={step===3?'work.create':'work.next'}/></div>
        </form></AccountLayout>;
}
