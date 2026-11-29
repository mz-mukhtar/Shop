import { Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AccountLayout from '../../../Components/AccountLayout';
import { buttonClass, quietClass } from '../../../Components/Catalog';
import { InventoryErrors, InventoryTable, cell } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';

export default function ReceiptShow({ receipt, postUrl, cancelUrl, editUrl, invalidSelection, stockUrl, operationKey }) {
    const { t } = useTranslation();
    const [cancelling, setCancelling] = useState(false);
    const dialog = useRef(null);
    const form = useForm({ operation_key: operationKey, lock_version: receipt.lock_version, confirmed: true });
    return <AccountLayout title="inventory.receipt" wide>
        <div className="flex flex-wrap justify-between gap-4"><div><h2 className="text-lg font-semibold">#{receipt.id} · {receipt.supplier}</h2><p className="mt-2 text-sm text-stone-600">{receipt.reference || '—'} · {receipt.received_date}</p></div><p className="rounded-lg bg-emerald-50 px-4 py-2 text-sm">{t(`inventory.${receipt.status}`)}</p></div>
        <p className="my-4 whitespace-pre-wrap break-words text-sm">{receipt.notes}</p>
        {invalidSelection && <p role="alert" className="mb-4 rounded-lg bg-amber-50 p-3">{t('inventory.replace_archived')}</p>}
        <ul className="divide-y divide-stone-200 md:hidden">{receipt.lines.map((line,i) =>
            <li key={i} className="py-3"><strong className="break-words">{line.name}</strong>
                <p>{line.quantity} {line.unit} · {t(`inventory.${line.stock_status}`)}</p>
                <p>{t('inventory.landed')} · {line.landed}</p></li>)}</ul>
        <div className="hidden md:block"><InventoryTable headings={['catalogui.name', 'inventory.quantity', 'inventory.purchase', 'inventory.transport', 'inventory.labor', 'inventory.landed', 'inventory.unit_landed', 'inventory.status']}>
            {receipt.lines.map((line, index) => <tr key={index}><td className={cell}>{line.name}</td><td className={cell}>{line.quantity} {t(`catalogui.${line.unit}`)}</td><td className={cell}>{line.purchase}</td><td className={cell}>{line.transport}</td><td className={cell}>{line.labor}</td><td className={cell}>{line.landed}</td><td className={cell}>{line.unit_landed}</td><td className={cell}>{t(`inventory.${line.stock_status}`)}</td></tr>)}
        </InventoryTable></div><div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{['purchase', 'transport', 'labor', 'landed'].map(component => <div key={component} className="rounded-xl bg-stone-50 p-4"><p className="text-sm text-stone-600">{t(`inventory.${component}`)}</p><p className="mt-2 break-all font-semibold">{receipt[component]} ETB</p></div>)}</div>
        <p className="my-5 text-sm text-stone-600">{t('inventory.unit_cost_help')}</p><InventoryErrors errors={form.errors} />
        <div className="flex flex-wrap gap-2">
        {receipt.status === 'posted' && <Link href={stockUrl} className={buttonClass}>{t('owner.check_stock')}</Link>}
        {editUrl && <Link href={editUrl} className={quietClass}>{t('inventory.edit_draft')}</Link>}
        {cancelUrl && <button type="button" className={quietClass} onClick={() => { setCancelling(true); dialog.current.showModal(); }}>{t('inventory.cancel_draft')}</button>}
        {postUrl && <button type="button" className={buttonClass} onClick={() => { setCancelling(false); dialog.current.showModal(); }}>{t('inventory.post')}</button>}</div>{cancelUrl && <dialog ref={dialog} aria-labelledby="post-title" className="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl p-6 backdrop:bg-stone-900/40"><h2 id="post-title" className="text-xl font-semibold">{t(cancelling ? 'inventory.cancel_draft' : 'inventory.post')}</h2><p className="my-5">{t(cancelling ? 'inventory.cancel_confirm' : 'inventory.post_confirm')}</p><form onSubmit={event => { event.preventDefault(); form.transform(() => ({ operation_key: operationKey, lock_version: receipt.lock_version, confirmed: true })); form.post(cancelling ? cancelUrl : postUrl, { onFinish: () => dialog.current?.close() }); }} className="flex flex-wrap gap-3"><button className={buttonClass} disabled={form.processing}>{t(form.processing ? 'authui.working' : 'catalogui.confirm')}</button><button type="button" disabled={form.processing} className={quietClass} onClick={() => dialog.current.close()}>{t('catalogui.cancel')}</button></form></dialog>}
    </AccountLayout>;
}
