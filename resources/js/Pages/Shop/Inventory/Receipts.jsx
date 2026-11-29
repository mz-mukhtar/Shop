import { Link } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { buttonClass, Pagination, Empty } from '../../../Components/Catalog';
import { InventoryTable, cell } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Receipts({ receipts, createUrl }) {
    const { t } = useTranslation();
    return <AccountLayout title="inventory.receipts" wide>{createUrl && <Link href={createUrl} className={buttonClass}>{t('inventory.receive')}</Link>}{!receipts.data.length ? <Empty /> : <InventoryTable headings={['inventory.receipt', 'inventory.supplier', 'inventory.reference', 'inventory.status']}>{receipts.data.map(receipt => <tr key={receipt.id}><td className={cell}><Link href={receipt.url} className="text-emerald-900 underline">#{receipt.id}</Link></td><td className={cell}>{receipt.supplier}</td><td className={cell}>{receipt.reference || '—'}</td><td className={cell}>{t(`inventory.${receipt.status}`)}</td></tr>)}</InventoryTable>}<Pagination links={receipts.links} /></AccountLayout>;
}
