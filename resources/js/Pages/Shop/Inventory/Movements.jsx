import AccountLayout from '../../../Components/AccountLayout';
import { Pagination, Empty } from '../../../Components/Catalog';
import { InventoryLinks, InventoryTable, cell } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';
export default function Movements({ movements, costs, links }) {
    const { t } = useTranslation();
    return <AccountLayout title="inventory.movements" wide><InventoryLinks links={links} />{!movements.data.length ? <Empty /> : <InventoryTable headings={['catalogui.name', 'inventory.quantity', 'inventory.reason', 'inventory.available_at', ...(costs ? ['inventory.purchase', 'inventory.transport', 'inventory.labor'] : [])]}>{movements.data.map(row => <tr key={row.id}><td className={cell}>{row.product}</td><td className={cell}>{row.quantity} {t(`catalogui.${row.unit}`)}</td><td className={cell}>{t(`inventory.${row.reason}`)}</td><td className={cell}>{row.posted_at}</td>{costs && ['purchase', 'transport', 'labor'].map(key => <td key={key} className={cell}>{row[key]}</td>)}</tr>)}</InventoryTable>}<Pagination links={movements.links} /></AccountLayout>;
}
