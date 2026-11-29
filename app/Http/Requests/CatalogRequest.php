<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows($this->routeIs('shop.suppliers.*') ? 'suppliers.manage' : 'catalog.manage');
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        if (! $this->routeIs('shop.products.*')) {
            return [];
        }

        return [
            'selling_price.*' => 'catalogui.price_help',
            'sku.*' => 'catalogui.code_help', 'barcode.*' => 'catalogui.code_help',
            'specifications.*.key.*' => 'catalogui.spec_key_help',
            'specifications.*.value.*' => 'catalogui.spec_value_help',
            'name.*' => 'catalogui.name_help',
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['sku', 'barcode'] as $field) {
            if (is_string($this->input($field))) {
                $normalized[$field] = strtoupper(trim($this->input($field)));
            }
        }
        $this->merge($normalized);
    }

    /** @return array<string, mixed> */
    public static function rulesFor(string $kind, bool $updating = false): array
    {
        $rules = ['tenant_id' => ['prohibited'], 'id' => ['prohibited'], 'archived_at' => ['prohibited'],
            'lock_version' => [$updating ? 'required' : 'prohibited', 'integer', 'min:1', 'max:4294967294']];
        if ($kind === 'lifecycle') {
            return $rules + ['archived' => ['required', 'boolean']];
        }
        $rules += ['name' => ['required', 'string', 'max:255']];
        if ($kind === 'category') {
            return $rules + ['description' => ['nullable', 'string', 'max:255'], 'slug' => ['prohibited']];
        }
        if ($kind === 'supplier') {
            return $rules + ['contact_person' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:50'],
                'email' => ['nullable', 'email:rfc', 'max:255'], 'address' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:4000']];
        }

        return $rules + [
            'sku' => ['required', 'string', 'regex:/\A[A-Za-z0-9._-]{1,64}\z/'],
            'barcode' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9._-]{1,64}\z/'],
            'category_id' => ['nullable', 'integer', 'min:1'], 'supplier_id' => ['prohibited'],
            'description' => ['nullable', 'string', 'max:8000'], 'unit' => ['required', 'string', 'max:30'],
            'selling_price' => ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/'],
            'is_published_publicly' => ['sometimes', 'boolean'], 'specifications' => ['sometimes', 'array', 'max:20'],
            'specifications.*' => ['array:key,value'], 'specifications.*.key' => ['required', 'string', 'max:40', 'distinct', 'regex:/\A[\pL\pN _.-]+\z/u', Rule::notIn(['tenant_id', 'cost', 'profit', 'margin', 'purchase_cost', 'landed_cost'])],
            'specifications.*.value' => ['required', 'string', 'max:200'],
            'parameters_json' => ['prohibited'], 'low_stock_threshold' => ['prohibited'], 'purchase_cost' => ['prohibited'], 'image_url' => ['prohibited'], 'image_path' => ['prohibited'],
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $kind = $this->routeIs('shop.categories.*') ? 'category' : ($this->routeIs('shop.suppliers.*') ? 'supplier' : 'product');

        return self::rulesFor($this->routeIs('*.lifecycle') ? 'lifecycle' : $kind, ! $this->routeIs('*.store'));
    }
}
