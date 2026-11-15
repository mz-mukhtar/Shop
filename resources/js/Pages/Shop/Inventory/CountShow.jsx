import { useForm } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { buttonClass, inputClass } from '../../../Components/Catalog';
import { InventoryErrors, InventoryTable, cell } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';
export default function CountShow({ count, submitUrl, reviewUrl }) {
    const { t } = useTranslation();
    const form = useForm({ lock_version: count.lock_version, lines: count.lines.map(line => ({ id: line.id, actual: line.actual })) });
    const review = useForm({ lock_version: count.lock_version });
    return <AccountLayout title="inventory.count" wide><p className="mb-4 font-semibold">#{count.id} · {t(`inventory.${count.status}`)}</p><p className="my-4 rounded-lg bg-amber-50 p-4 text-sm">{t('inventory.count_gate')}</p><p className="my-4 break-words text-sm">{count.notes}</p><InventoryErrors errors={{ ...form.errors, ...review.errors }} /><form onSubmit={event => { event.preventDefault(); form.post(submitUrl); }}><InventoryTable headings={['catalogui.name', 'inventory.expected', 'inventory.actual']}>{count.lines.map((line, index) => <tr key={line.id}><td className={cell}>{line.name} · {t(`catalogui.${line.unit}`)}</td><td className={cell}>{line.expected}</td><td className={cell}>{submitUrl ? <input aria-label={`${t('inventory.actual')} ${line.name}`} name={`actual.${line.id}`} className={`${inputClass} min-w-32`} inputMode="decimal" required value={form.data.lines[index].actual} onChange={event => form.setData('lines', form.data.lines.map((entry, i) => i === index ? { ...entry, actual: event.target.value } : entry))} /> : line.actual}</td></tr>)}</InventoryTable>{submitUrl && <button className={buttonClass} disabled={form.processing}>{t('inventory.submit_count')}</button>}</form>{reviewUrl && <form onSubmit={event => { event.preventDefault(); review.transform(data => ({ ...data, lock_version: count.lock_version })); review.post(reviewUrl); }}><button className={buttonClass} disabled={review.processing}>{t('inventory.review_count')}</button></form>}</AccountLayout>;
}
