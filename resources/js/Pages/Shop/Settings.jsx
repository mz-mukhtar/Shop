import { useForm } from '@inertiajs/react';
import AccountLayout, { Field, Submit } from '../../Components/AccountLayout';
import { Errors } from '../../Components/Administration';
import { useTranslation } from '../../hooks/useTranslation';

export default function Settings({ shop, action, canPublish }) {
    const { t } = useTranslation();
    const days = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
    const hours = Object.fromEntries(days.map(day => [day, shop.working_hours?.[day] ?? (['Mon','Tue','Wed','Thu','Fri'].includes(day) ? shop.working_hours?.['Mon-Fri'] : '') ?? '']));
    const form = useForm({ name: shop.name, description: shop.description ?? '', phone: shop.phone ?? '', email: shop.email ?? '', address: shop.address ?? '', working_hours: hours, ...(canPublish ? { is_public_in_directory: shop.is_public_in_directory } : {}) });
    return <AccountLayout title="adminui.settings" wide><form className="space-y-5" onSubmit={e => { e.preventDefault(); form.patch(action); }}><Errors form={form} />{[['name','adminui.shop_name'],['description','adminui.description'],['phone','adminui.phone'],['email','authui.email'],['address','adminui.address']].map(([name,label]) => <Field key={name} name={name} label={label} required={name === 'name'} type={name === 'email' ? 'email' : 'text'} value={form.data[name]} onChange={e => form.setData(name,e.target.value)} error={form.errors[name]} />)}<fieldset className="grid gap-4 sm:grid-cols-2"><legend className="mb-4 font-medium">{t('adminui.hours')}</legend>{days.map(day => <Field key={day} name={`hours_${day}`} label={`adminui.${day}`} value={form.data.working_hours[day]} onChange={e => form.setData('working_hours',{...form.data.working_hours,[day]:e.target.value})} />)}</fieldset>{canPublish && <label className="flex items-center gap-3 text-sm"><input name="is_public_in_directory" type="checkbox" checked={form.data.is_public_in_directory} onChange={e => form.setData('is_public_in_directory',e.target.checked)} />{t('adminui.public_visibility')}</label>}<Submit processing={form.processing} label="adminui.save" /></form></AccountLayout>;
}
