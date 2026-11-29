import { Link, useForm } from '@inertiajs/react';
import { useLayoutEffect, useRef } from 'react';
import AccountLayout from '../../../Components/AccountLayout';
import { Input, buttonClass, quietClass } from '../../../Components/Catalog';
import { useTranslation } from '../../../hooks/useTranslation';

export default function ProductForm({ product, categories, action, indexUrl }) {
    const { t } = useTranslation();
    const optional = useRef(null);
    const element = useRef(null);
    const summary = useRef(null);
    const form = useForm({
        name: product?.name ?? '', selling_price: product?.selling_price ?? '', unit: product?.unit ?? 'pcs',
        sku: product?.sku ?? '', description: product?.description ?? '', barcode: product?.barcode ?? '',
        category_id: product?.category_id ?? '', specifications: product?.specifications ?? [],
        ...(product ? { lock_version: product.lock_version } : {}),
    });
    const hasDetails = Boolean(product?.description || product?.category_id || product?.barcode || product?.specifications.length);
    function submit(event) {
        event.preventDefault();
        if (form.processing) return;
        form[product ? 'patch' : 'post'](action);
    }
    useLayoutEffect(() => {
        const fields = Object.keys(form.errors);
        if (!fields.length || fields.includes('operation')) return;
        if (fields.some(key => ['description', 'category_id', 'barcode', 'specifications'].includes(key.split('.')[0]))) {
            optional.current.open = true;
        }
        (element.current?.querySelector('[aria-invalid=true]') || summary.current)?.focus();
    }, [form.errors]);
    function specification(index, key, value) {
        form.setData('specifications', form.data.specifications.map((row, i) => i === index ? { ...row, [key]: value } : row));
    }
    return <AccountLayout title={product ? 'catalogui.edit_product' : 'catalogui.create_product'} wide>
        {product?.archived ? <p>{t('catalogui.archived_edit')}</p> : <form ref={element} noValidate onSubmit={submit} className="max-w-2xl space-y-5">
            {Object.keys(form.errors).length > 0 && <p ref={summary} tabIndex={-1} role="alert" className="rounded-lg bg-red-50 p-3 text-red-800">{t('owner.check_fields')}</p>}
            <Input name="name" label="owner.product_name" form={form} required maxLength={255} />
            <div className="grid gap-5 sm:grid-cols-2">
                <Input name="selling_price" form={form} required inputMode="decimal" placeholder="125.50" />
                <Input name="unit" form={form}>
                    <option value="pcs">{t('catalogui.pcs')}</option><option value="kg">{t('catalogui.kg')}</option>
                    {product && !['pcs', 'kg'].includes(product.unit) && <option>{product.unit}</option>}
                </Input>
            </div>
            <Input name="sku" form={form} required maxLength={64} hint="catalogui.code_help" />
            <details ref={optional} open={hasDetails || undefined} className="rounded-lg border border-stone-200 px-4">
                <summary className="cursor-pointer py-3 font-semibold">{t('owner.optional')}</summary>
                <div className="space-y-4 pb-4">
                    <Input name="description" form={form} multiline rows={3} maxLength={8000} />
                    <Input name="category_id" label="catalogui.category" form={form}>
                        <option value="">{t('catalogui.none')}</option>
                        {product?.category_id && !categories.some(c => c.id === product.category_id) && <option value={product.category_id}>{product.category_name}</option>}
                        {categories.map(category => <option key={category.id} value={category.id}>{category.name}</option>)}
                    </Input>
                    <Input name="barcode" form={form} maxLength={64} />
                    <fieldset className="space-y-3"><legend className="font-medium">{t('catalogui.specifications')}</legend>
                        {form.errors.specifications && <p className="text-sm text-red-800">{t('catalogui.invalid_specs')}</p>}
                        {form.data.specifications.map((spec, index) => <div key={index} className="grid gap-2 sm:grid-cols-2">
                            {['key', 'value'].map(key => {
                                const name = `specifications.${index}.${key}`;
                                return <Input key={key} name={name} label={`catalogui.spec_${key}`} form={form} value={spec[key]}
                                    onChange={e => specification(index, key, e.target.value)} maxLength={key === 'key' ? 40 : 200} />;
                            })}
                            <button type="button" className={quietClass} onClick={() => form.setData('specifications', form.data.specifications.filter((_, i) => i !== index))}>{t('catalogui.remove')}</button>
                        </div>)}
                        <button type="button" disabled={form.data.specifications.length >= 20} className={quietClass}
                            onClick={() => form.setData('specifications', [...form.data.specifications, { key: '', value: '' }])}>{t('catalogui.add_spec')}</button>
                    </fieldset>
                </div>
            </details>
            <div className="flex flex-wrap gap-3"><button disabled={form.processing} className={buttonClass}>{t(form.processing ? 'authui.working' : 'catalogui.save')}</button>
                <Link className={quietClass} href={product?.url || indexUrl}>{t('catalogui.cancel')}</Link></div>
        </form>}
    </AccountLayout>;
}
