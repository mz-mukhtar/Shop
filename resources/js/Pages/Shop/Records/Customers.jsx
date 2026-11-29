import AccountLayout from '../../../Components/AccountLayout';
import { ActionForm,Field,Pager,quietClass } from '../../../Components/Retail';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Customers({records,query,canEdit,canExport}) {
    const {t}=useTranslation();
    const fields=r=><><Field label="adminui.name" name="name" defaultValue={r?.name} required maxLength={120}/><Field label="adminui.phone" name="phone" type="tel" defaultValue={r?.phone} maxLength={40}/></>;
    return <AccountLayout title="retail.customers"><div className="space-y-4">
        <form><Field label="catalogui.search" name="q" type="search" defaultValue={query}/><button className={quietClass}>{t('catalogui.search')}</button></form>
        {canEdit && <details><summary className="min-h-11 font-semibold">{t('retail.add_customer')}</summary><ActionForm path="/shop/customers" label="catalogui.save">{fields()}</ActionForm></details>}
        {records.data.map(r=><article className="border-b pb-3 wrap-anywhere" key={r.id}><h2 className="font-semibold">{r.name}</h2><p>{r.phone}</p>
            {canEdit && <details><summary className="min-h-11">{t('retail.edit_customer')}</summary><ActionForm path={'/shop/customers/'+r.id} fixed={{version:r.lock_version}} label="catalogui.save">{fields(r)}</ActionForm></details>}</article>)}
        {!records.data.length && <p>{t('catalogui.empty')}</p>}<Pager page={records}/>
        {canExport && <a className={quietClass} href={'/shop/customers/export?q='+encodeURIComponent(query)}>{t('retail.export')}</a>}
    </div></AccountLayout>;
}
