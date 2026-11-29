import AccountLayout from '../../Components/AccountLayout';
import { PlanReadiness } from '../../Components/Administration';
import { useTranslation } from '../../hooks/useTranslation';

export default function Plans({ plans }) {
    const { t } = useTranslation();
    return <AccountLayout title="work.plans" wide><PlanReadiness plans={plans}/><div className="grid gap-3 sm:grid-cols-3">{plans.map(p =>
        <section className="task-tile" key={p.id}><h2 className="text-xl font-semibold">{p.name}</h2><p>{p.price_monthly} ETB · {t('home.month')}</p>
        <p>{p.max_users} {t('adminui.staff_slots')} · {p.max_products} {t('catalogui.products')}</p></section>)}</div></AccountLayout>;
}
