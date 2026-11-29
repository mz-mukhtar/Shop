import { Link, useForm, usePage } from '@inertiajs/react';
import AccountLayout, { Field, Submit } from '../../Components/AccountLayout';
import { Errors } from '../../Components/Administration';
import { useTranslation } from '../../hooks/useTranslation';

const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const fields = [
    ['name', 'adminui.shop_name'], ['description', 'adminui.description'], ['phone', 'adminui.phone'],
    ['email', 'authui.email'], ['address', 'adminui.address'],
];
const publicationSettings = [
    ['confirm_public_contact', 'directory.confirmContact'],
    ['publish_working_hours', 'directory.publishHours'],
    ['is_public_in_directory', 'adminui.public_visibility'],
];

export default function Settings({ shop, action, canPublish, contactConfirmed }) {
    const { t } = useTranslation();
    const staff = usePage().props.navigation.find(link => link.label === 'adminui.staff');
    const hours = Object.fromEntries(days.map((day, index) => [
        day, shop.working_hours?.[day] ?? (index < 5 ? shop.working_hours?.['Mon-Fri'] : '') ?? '',
    ]));
    const form = useForm({
        name: shop.name, description: shop.description ?? '', phone: shop.phone ?? '',
        email: shop.email ?? '', address: shop.address ?? '', working_hours: hours,
        ...(canPublish ? {
            confirm_public_contact: contactConfirmed, publish_working_hours: !!shop.publish_working_hours,
            is_public_in_directory: shop.is_public_in_directory,
        } : {}),
    });

    function updateField(name, value) {
        if (canPublish && (name === 'email' || name === 'phone')) {
            form.setData(previous => ({ ...previous, [name]: value, confirm_public_contact: false }));
        } else {
            form.setData(name, value);
        }
    }

    return <AccountLayout title="adminui.settings" wide>
        <nav className="mb-5 flex flex-wrap gap-2 border-b border-stone-200 pb-4">
            <a className="market-action border" href="#profile">{t('owner.profile')}</a>
            {staff && <Link className="market-action border" href={staff.url}>{t('adminui.staff')}</Link>}
            <Link className="market-action border" href="/shop/settings/returns">{t('retail.approval_settings')}</Link>
        </nav>
        <h2 id="profile" className="mb-4 text-xl font-semibold">{t('owner.profile')}</h2>
        <form className="space-y-5" onSubmit={event => { event.preventDefault(); form.patch(action); }}>
            <Errors form={form} />
            {fields.map(([name, label]) => <Field key={name} name={name} label={label} required={name === 'name'}
                type={name === 'email' ? 'email' : 'text'} value={form.data[name]} error={form.errors[name]}
                onChange={event => updateField(name, event.target.value)} />)}
            <fieldset className="grid gap-4 sm:grid-cols-2">
                <legend className="mb-4 font-medium">{t('adminui.hours')}</legend>
                {days.map(day => <Field key={day} name={`hours_${day}`} label={`adminui.${day}`} value={form.data.working_hours[day]}
                    onChange={event => form.setData('working_hours', { ...form.data.working_hours, [day]: event.target.value })} />)}
            </fieldset>
            {canPublish && publicationSettings.map(([name, label]) => <label key={name} className="flex min-h-11 items-center gap-3">
                <input type="checkbox" name={name} checked={form.data[name]} onChange={event => form.setData(name, event.target.checked)} />
                {t(label)}
            </label>)}
            <Submit processing={form.processing} label="adminui.save" />
        </form>
    </AccountLayout>;
}
