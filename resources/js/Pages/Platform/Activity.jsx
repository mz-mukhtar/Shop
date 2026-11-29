import { Link } from '@inertiajs/react';
import AccountLayout from '../../Components/AccountLayout';
import { Pager } from '../../Components/Retail';
import { useTranslation } from '../../hooks/useTranslation';

export default function Activity({ events }) {
    const { t } = useTranslation();
    return <AccountLayout title="work.activity" wide><ol className="divide-y divide-stone-200">{events.data.map(e =>
        <li className="py-3" key={e.id}><Link className="inline-flex min-h-11 items-center font-semibold underline" href={'/platform/shops/'+e.shop_id}>{e.shop}</Link>
        <p>{t('adminui.event_'+e.event.replaceAll('.','_'))} · {e.created_at} UTC</p></li>)}</ol>{!events.data.length && <p>{t('adminui.empty')}</p>}<Pager page={events}/></AccountLayout>;
}
