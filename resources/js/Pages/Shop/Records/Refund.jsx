import AccountLayout from '../../../Components/AccountLayout';
import { money } from '../../../Components/Retail';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Refund({ reference, refund, tax, posted }) {
    const { t } = useTranslation();
    return <AccountLayout title="retail.event_refund"><h2 className="font-semibold">{reference}</h2>
        <p>{t('retail.refunds')} · {money(refund)} ETB</p><p>{t('retail.tax')} · {money(tax)} ETB</p>
        <p>{posted} UTC</p></AccountLayout>;
}
