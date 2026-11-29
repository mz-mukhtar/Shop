import { useRef, useState } from 'react';
import ReceiptLookup from '../../../Components/ReceiptLookup';
import { useForm } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { Input, inputClass, buttonClass, quietClass } from '../../../Components/Catalog';
import { InventoryErrors } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';

const emptyLine = () => ({ product_id: '', unit: 'pcs', quantity: '', unit_purchase_cost: '', stock_status: 'saleable', zero_cost_acknowledged: false });
function fixedAmount(value, scale) {
    if (typeof value !== 'string' || !/^[0-9]{1,20}(?:\.[0-9]+)?$/.test(value)) return null;
    const [whole, fraction = ''] = value.split('.');
    return fraction.length > scale ? null : BigInt(whole + fraction.padEnd(scale, '0'));
}

function purchaseEstimate(lines) {
    let total = 0n;
    for (const line of lines) {
        const quantity = fixedAmount(line.quantity, 3);
        const cost = fixedAmount(line.unit_purchase_cost, 4);
        if (!line.product_id || quantity === null || cost === null || quantity === 0n || (line.unit === 'pcs' && line.quantity.includes('.'))) return null;
        total += (quantity * cost + 500n) / 1000n;
    }
    return (total / 10000n).toString() + '.' + (total % 10000n).toString().padStart(4, '0');
}

export default function ReceiptForm({ products, supplier, productSearch, supplierSearch, draft, version, action, operationKey, today }) {
    const { t } = useTranslation();
    const element = useRef(null);
    const summary = useRef(null);
    const [selectedSupplier, setSupplier] = useState(supplier);
    const [selectedProducts, setProducts] = useState(Object.fromEntries(products.map(p => [p.id, p])));
    const form = useForm({ operation_key: operationKey, supplier_id: '', received_date: today, reference_no: '', notes: '', transport_total: '0.00', labor_total: '0.00', lines: [emptyLine()], ...(draft || {}), ...(draft ? { lock_version: version } : {}) });
    const estimatedPurchase = purchaseEstimate(form.data.lines);
    function update(index, values) { form.setData('lines', form.data.lines.map((line, i) => i === index ? { ...line, ...values } : line)); }
    function submit(event) {
        event.preventDefault();
        form[draft ? 'patch' : 'post'](action, { onError(errors) {
            if (errors.operation) return;
            requestAnimationFrame(() => {
                const field = Object.keys(errors).map(key => element.current?.elements.namedItem(key)).find(Boolean);
                (field || summary.current)?.focus();
            });
        } });
    }
    return <AccountLayout title={draft ? "inventory.edit_draft" : "inventory.receive"} wide><p className="mb-6 text-sm text-stone-600">{t('inventory.draft_help')}</p><form ref={element} onSubmit={submit} className="space-y-6">
        <div ref={summary} tabIndex={-1}><InventoryErrors errors={form.errors} /></div>
        <h2 className="text-lg font-semibold">{t('inventory.supplier')}</h2>
        <div className="supplier-lookup"><ReceiptLookup endpoint={supplierSearch} label="inventory.supplier" name="supplier_id" selected={selectedSupplier} value={form.data.supplier_id} error={form.errors.supplier_id}
            onSelect={item => { setSupplier(item); form.setData('supplier_id',item?.id ?? ''); }} /></div>
        <h2 className="text-lg font-semibold">{t('catalogui.products')}</h2>
        <div className="space-y-5">{form.data.lines.map((line, index) => <fieldset key={index} className="receipt-line"><legend className="px-2 font-medium">{t('inventory.line')} {index + 1}</legend><div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <ReceiptLookup endpoint={productSearch} name={`lines.${index}.product_id`} label="catalogui.products" value={line.product_id}
                selected={selectedProducts[line.product_id]} error={form.errors[`lines.${index}.product_id`]} onSelect={item => {
                    if (item) setProducts(prev => ({ ...prev, [item.id]: item }));
                    update(index, { product_id: item?.id ?? '', unit: item?.unit ?? 'pcs' });
                }} />
            <label className="text-sm">{t('inventory.quantity')} · {t(`catalogui.${line.unit}`)}<input name={`lines.${index}.quantity`} required inputMode="decimal" aria-invalid={!!form.errors[`lines.${index}.quantity`]} aria-describedby={`qty-error-${index}`} className={`${inputClass} mt-2`} value={line.quantity} onChange={event => update(index, { quantity: event.target.value })} /><span id={`qty-error-${index}`} className="text-red-800">{form.errors[`lines.${index}.quantity`] && t(form.errors[`lines.${index}.quantity`])}</span></label>
            <label className="text-sm">{t('inventory.unit_purchase')} · ETB<input name={`lines.${index}.unit_purchase_cost`} required inputMode="decimal" aria-invalid={!!form.errors[`lines.${index}.unit_purchase_cost`]} aria-describedby={`cost-error-${index}`} className={`${inputClass} mt-2`} value={line.unit_purchase_cost} onChange={event => update(index, { unit_purchase_cost: event.target.value })} /><span id={`cost-error-${index}`} className="text-red-800">{form.errors[`lines.${index}.unit_purchase_cost`] && t(form.errors[`lines.${index}.unit_purchase_cost`])}</span></label>
            <details className="sm:col-span-2 lg:col-span-3" open={line.stock_status === 'quarantined' || line.zero_cost_acknowledged || form.errors[`lines.${index}.zero_cost_acknowledged`] || form.errors[`lines.${index}.stock_status`] ? true : undefined}><summary className="min-h-11 cursor-pointer py-2 font-medium">{t('inventory.status')} · {t('inventory.'+line.stock_status)}</summary><label className="text-sm">{t('inventory.status')}<select name={`lines.${index}.stock_status`} className={`${inputClass} mt-2`} value={line.stock_status} onChange={event => update(index, { stock_status: event.target.value })}><option value="saleable">{t('inventory.saleable')}</option><option value="quarantined">{t('inventory.quarantined')}</option></select></label>
            <label className="flex items-center gap-3 text-sm"><input type="checkbox" name={`lines.${index}.zero_cost_acknowledged`} checked={line.zero_cost_acknowledged} onChange={event => update(index, { zero_cost_acknowledged: event.target.checked })} />{t('inventory.zero_ack')}</label></details>
        </div>{form.data.lines.length > 1 && <button type="button" className={`${quietClass} mt-4`} onClick={() => form.setData('lines', form.data.lines.filter((_, i) => i !== index))}>{t('catalogui.remove')}</button>}</fieldset>)}</div>
        <button type="button" className={quietClass} disabled={form.data.lines.length >= 100} onClick={() => form.setData('lines', [...form.data.lines, emptyLine()])}>{t('inventory.add_line')}</button>
        <details className="rounded-xl border border-stone-200 px-3" open={form.errors.reference_no || form.errors.notes || draft?.notes || draft?.reference_no ? true : undefined}>
            <summary className="min-h-11 cursor-pointer py-2 font-medium">{t('owner.optional')}</summary>
            <div className="grid gap-3 pb-3 sm:grid-cols-2"><Input name="reference_no" label="inventory.reference" form={form} maxLength={120} /><Input name="notes" label="inventory.notes" form={form} maxLength={2000} /></div>
        </details>
        <section className="receipt-review"><h2 className="text-lg font-semibold">{t('inventory.review')}</h2>
            <p aria-live="polite">{t('catalogui.products')} · {form.data.lines.filter(line => line.product_id).length}</p>
            {estimatedPurchase !== null && <p>{t('work.purchase_estimate')} <strong>{estimatedPurchase} ETB</strong></p>}
        </section><Input name="received_date" type="date" label="inventory.received_date" form={form} required />
        <div className="grid gap-5 sm:grid-cols-2"><Input name="transport_total" label="inventory.transport" form={form} required inputMode="decimal" /><Input name="labor_total" label="inventory.labor" form={form} required inputMode="decimal" /></div>
        <p className="text-sm text-stone-600">{t('inventory.allocation_help')}</p><button disabled={form.processing} className={buttonClass}>{t(form.processing ? 'authui.working' : 'inventory.preview')}</button>
    </form></AccountLayout>;
}
