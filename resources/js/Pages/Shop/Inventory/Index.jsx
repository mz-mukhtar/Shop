import { Link } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { Search, Pagination, Empty } from '../../../Components/Catalog';
import { InventoryLinks, InventoryTable, cell } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Inventory({ products, filters, indexUrl, links, costs }) {
    const { t } = useTranslation();
    return <AccountLayout title="inventory.title" wide>
        <InventoryLinks links={links} /><Search url={indexUrl} filters={filters} />
        {!products.data.length ? <Empty /> : <InventoryTable headings={['catalogui.name', 'catalogui.unit', 'inventory.on_hand', 'inventory.available', ...(costs ? ['inventory.value'] : [])]}>
            {products.data.map(product => <tr key={product.id}><td className={cell}><Link href={product.url} className="font-medium text-emerald-900 underline">{product.name}</Link><p className="text-xs text-stone-500">{product.sku}</p>{product.legacy_pending && <p className="mt-2 max-w-56 text-xs text-amber-800">{t('inventory.legacy_pending')}</p>}{product.low_stock && <p className="text-xs text-amber-800">{t('inventory.low_stock')}</p>}</td><td className={cell}>{t(`catalogui.${product.unit}`)}</td><td className={cell}>{product.on_hand}</td><td className={cell}>{product.available}</td>{costs && <td className={cell}>{product.value} ETB</td>}</tr>)}
        </InventoryTable>}<Pagination links={products.links} />
    </AccountLayout>;
}
