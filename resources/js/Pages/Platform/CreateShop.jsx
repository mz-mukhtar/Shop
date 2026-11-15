import AccountLayout, { Field, Submit } from '../../Components/AccountLayout';
import { Errors, Password, PlanFields, useAdminForm } from '../../Components/Administration';

export default function CreateShop({ plans, operationKey }) {
    const form = useAdminForm({ operation_key: operationKey, name: '', slug: '', owner_name: '', owner_email: '', plan_id: '', ends_at: '' });
    function submit(event) { event.preventDefault(); form.post('/platform/shops', { onFinish: () => form.reset('current_password') }); }
    return <AccountLayout title="adminui.create_shop"><form onSubmit={submit} className="space-y-5"><Errors form={form} />{[['name', 'adminui.shop_name'], ['slug', 'adminui.slug'], ['owner_name', 'adminui.owner_name'], ['owner_email', 'adminui.owner_email']].map(([name, label]) => <Field key={name} name={name} label={label} required type={name === 'owner_email' ? 'email' : 'text'} value={form.data[name]} onChange={e => form.setData(name, e.target.value)} error={form.errors[name]} />)}<PlanFields form={form} plans={plans} /><Password form={form} /><Submit processing={form.processing} label="adminui.provision" /></form></AccountLayout>;
}
