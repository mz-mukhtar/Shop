import { Link, useForm } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { buttonClass, Input, Pagination } from '../../../Components/Catalog';
import { InventoryErrors, InventoryTable, cell } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';
export default function Counts({ counts, products, action }) {
    const { t } = useTranslation();
    const form = useForm({ products: [], notes: '' });
    return <AccountLayout title="inventory.counts" wide><p className="mb-6 rounded-lg bg-amber-50 p-4 text-sm">{t('inventory.count_gate')}</p><form onSubmit={event => { event.preventDefault(); form.post(action); }} className="space-y-5"><InventoryErrors errors={form.errors} /><fieldset><legend className="mb-3 font-medium">{t('inventory.count_products')}</legend><div className="grid max-h-72 gap-2 overflow-y-auto rounded-lg border p-4 sm:grid-cols-2">{products.map(product => <label key={product.id} className="flex items-start gap-3 text-sm"><input type="checkbox" name="products" value={product.id} checked={form.data.products.includes(product.id)} onChange={event => form.setData('products', event.target.checked ? [...form.data.products, product.id] : form.data.products.filter(id => id !== product.id))} />{product.name} · {t(`catalogui.${product.unit}`)}</label>)}</div></fieldset><Input name="notes" label="inventory.notes" form={form} maxLength={2000} /><button disabled={form.processing || !form.data.products.length} className={buttonClass}>{t('inventory.create_count')}</button></form><InventoryTable headings={['inventory.count', 'inventory.status']}>{counts.data.map(count => <tr key={count.id}><td className={cell}><Link href={count.url} className="text-emerald-900 underline">#{count.id}</Link></td><td className={cell}>{t(`inventory.${count.status}`)}</td></tr>)}</InventoryTable><Pagination links={counts.links} /></AccountLayout>;
}
