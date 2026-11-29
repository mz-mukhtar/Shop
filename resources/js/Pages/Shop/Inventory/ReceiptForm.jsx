import { useForm } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { Input, inputClass, buttonClass, quietClass } from '../../../Components/Catalog';
import { InventoryErrors } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';

const emptyLine = () => ({ product_id: '', unit: 'pcs', quantity: '', unit_purchase_cost: '', stock_status: 'saleable', zero_cost_acknowledged: false });
export default function ReceiptForm({ products, suppliers, action, operationKey, today }) {
    const { t } = useTranslation();
    const form = useForm({ operation_key: operationKey, supplier_id: '', received_date: today, reference_no: '', notes: '', transport_total: '0.00', labor_total: '0.00', lines: [emptyLine()] });
    function update(index, values) { form.setData('lines', form.data.lines.map((line, i) => i === index ? { ...line, ...values } : line)); }
    return <AccountLayout title="inventory.receive" wide><p className="mb-6 text-sm text-stone-600">{t('inventory.draft_help')}</p><form onSubmit={event => { event.preventDefault(); form.post(action); }} className="space-y-6">
        <InventoryErrors errors={form.errors} />
        <div className="grid gap-5 sm:grid-cols-2"><label className="text-sm font-medium">{t('inventory.supplier')}<select name="supplier_id" required className={`${inputClass} mt-2`} value={form.data.supplier_id} onChange={event => form.setData('supplier_id', event.target.value)}><option value="">{t('inventory.select')}</option>{suppliers.map(supplier => <option key={supplier.id} value={supplier.id}>{supplier.name}</option>)}</select></label><Input name="received_date" type="date" label="inventory.received_date" form={form} required /><Input name="reference_no" label="inventory.reference" form={form} maxLength={120} /><Input name="notes" label="inventory.notes" form={form} maxLength={2000} /></div>
        <div className="space-y-5">{form.data.lines.map((line, index) => <fieldset key={index} className="min-w-0 rounded-xl border border-stone-200 p-4"><legend className="px-2 font-medium">{t('inventory.line')} {index + 1}</legend><div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <label className="min-w-0 text-sm">{t('catalogui.products')}<select name={`lines.${index}.product_id`} required className={`${inputClass} mt-2`} value={line.product_id} onChange={event => { const product = products.find(p => p.id === Number(event.target.value)); update(index, { product_id: event.target.value, unit: product?.unit || 'pcs' }); }}><option value="">{t('inventory.select')}</option>{products.map(product => <option key={product.id} value={product.id}>{product.name} · {product.sku}</option>)}</select></label>
            <label className="text-sm">{t('inventory.quantity')} · {t(`catalogui.${line.unit}`)}<input name={`lines.${index}.quantity`} required inputMode="decimal" className={`${inputClass} mt-2`} value={line.quantity} onChange={event => update(index, { quantity: event.target.value })} /></label>
            <label className="text-sm">{t('inventory.unit_purchase')} · ETB<input name={`lines.${index}.unit_purchase_cost`} required inputMode="decimal" className={`${inputClass} mt-2`} value={line.unit_purchase_cost} onChange={event => update(index, { unit_purchase_cost: event.target.value })} /></label>
            <label className="text-sm">{t('inventory.status')}<select name={`lines.${index}.stock_status`} className={`${inputClass} mt-2`} value={line.stock_status} onChange={event => update(index, { stock_status: event.target.value })}><option value="saleable">{t('inventory.saleable')}</option><option value="quarantined">{t('inventory.quarantined')}</option></select></label>
            <label className="flex items-center gap-3 text-sm"><input type="checkbox" checked={line.zero_cost_acknowledged} onChange={event => update(index, { zero_cost_acknowledged: event.target.checked })} />{t('inventory.zero_ack')}</label>
        </div>{form.data.lines.length > 1 && <button type="button" className={`${quietClass} mt-4`} onClick={() => form.setData('lines', form.data.lines.filter((_, i) => i !== index))}>{t('catalogui.remove')}</button>}</fieldset>)}</div>
        <button type="button" className={quietClass} disabled={form.data.lines.length >= 100} onClick={() => form.setData('lines', [...form.data.lines, emptyLine()])}>{t('inventory.add_line')}</button>
        <div className="grid gap-5 sm:grid-cols-2"><Input name="transport_total" label="inventory.transport" form={form} required inputMode="decimal" /><Input name="labor_total" label="inventory.labor" form={form} required inputMode="decimal" /></div>
        <p className="text-sm text-stone-600">{t('inventory.allocation_help')}</p><button disabled={form.processing} className={buttonClass}>{t(form.processing ? 'authui.working' : 'inventory.preview')}</button>
    </form></AccountLayout>;
}
