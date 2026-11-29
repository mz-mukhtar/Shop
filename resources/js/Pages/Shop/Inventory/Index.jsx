import { Link } from '@inertiajs/react';
import AccountLayout from '../../../Components/AccountLayout';
import { Search, Pagination, Empty } from '../../../Components/Catalog';
import { InventoryLinks, InventoryTable, cell } from '../../../Components/Inventory';
import { useTranslation } from '../../../hooks/useTranslation';

export default function Inventory({ products, filters, indexUrl, links, costs }) {
    const { t } = useTranslation();
    return <AccountLayout title="inventory.title" wide>
        <InventoryLinks links={links} /><Search url={indexUrl} filters={filters} />
        {!products.data.length ? <Empty /> : <><ul className="divide-y divide-stone-200 md:hidden">{products.data.map(p =>
            <li key={p.id} className="py-4"><Link href={p.url} className="block break-words font-semibold text-emerald-950 underline">{p.name}</Link>
                <p>{t('inventory.available')} · <strong>{p.available} {p.unit}</strong></p>
                <p className="text-sm">{t('catalogui.sku')} · {p.sku}</p><p className="text-sm">{t('inventory.on_hand')} · {p.on_hand} {p.unit}</p>
                {p.legacy_pending && <p className="text-sm text-amber-900">{t('inventory.legacy_pending')}</p>}
                {p.low_stock && <p>{t('inventory.low_stock')}</p>}</li>)}</ul><div className="hidden md:block"><InventoryTable headings={['catalogui.name', 'catalogui.unit', 'inventory.on_hand', 'inventory.available', ...(costs ? ['inventory.value'] : [])]}>
            {products.data.map(product => <tr key={product.id}><td className={cell}><Link href={product.url} className="font-medium text-emerald-900 underline">{product.name}</Link><p className="text-xs text-stone-500">{product.sku}</p>{product.legacy_pending && <p className="mt-2 max-w-56 text-xs text-amber-800">{t('inventory.legacy_pending')}</p>}{product.low_stock && <p className="text-xs text-amber-800">{t('inventory.low_stock')}</p>}</td><td className={cell}>{t(`catalogui.${product.unit}`)}</td><td className={cell}>{product.on_hand}</td><td className={cell}>{product.available}</td>{costs && <td className={cell}>{product.value} ETB</td>}</tr>)}
        </InventoryTable></div></>}<Pagination links={products.links} />
    </AccountLayout>;
}
