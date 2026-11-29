import { Link } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { Pagination, quietClass } from '../../../Components/Catalog';
import { InventoryLinks, InventoryTable, LegacyNotice, cell } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';
export default function StockShow({ product, balance, batches, costs, links, movementUrl }) {
    const { t } = useTranslation();
    return <AccountLayout title="inventory.stock" wide><InventoryLinks links={links} /><h2 className="text-xl font-semibold">{product.name}</h2><p className="my-2 text-sm">{product.sku} · {t(`catalogui.${product.unit}`)}</p>{balance.legacy_pending && <LegacyNotice />}<div className="my-5 grid gap-3 sm:grid-cols-3">{['on_hand', 'available', 'quarantined'].map(key => <div key={key} className="rounded-lg bg-stone-50 p-4"><p>{t(`inventory.${key}`)}</p><strong>{balance[key]}</strong></div>)}</div><Link href={movementUrl} className={quietClass}>{t('inventory.movements')}</Link><InventoryTable headings={['inventory.batch', 'inventory.status', 'inventory.remaining', 'inventory.available_at', ...(costs ? ['inventory.purchase', 'inventory.transport', 'inventory.labor'] : [])]}>{batches.data.map(batch => <tr key={batch.id}><td className={cell}>{batch.batch_code}</td><td className={cell}>{t(`inventory.${batch.status}`)}</td><td className={cell}>{batch.remaining ?? '—'}</td><td className={cell}>{batch.available_at || '—'}</td>{costs && ['purchase', 'transport', 'labor'].map(key => <td key={key} className={cell}>{batch[key] ?? '—'}</td>)}</tr>)}</InventoryTable><Pagination links={batches.links} /></AccountLayout>;
}
