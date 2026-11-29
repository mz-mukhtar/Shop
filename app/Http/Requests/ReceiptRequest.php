<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('inventory.receive') && Gate::allows('costs.view');
    }

    public static function receiptRules(): array
    {
        return [
            'tenant_id' => ['prohibited'], 'actor_id' => ['prohibited'], 'batch_id' => ['prohibited'],
            'operation_key' => ['required', 'uuid'], 'supplier_id' => ['required', 'integer', 'min:1'],
            'received_date' => ['required', 'date_format:Y-m-d'], 'reference_no' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'], 'transport_total' => ['required', 'string', 'max:20'], 'labor_total' => ['required', 'string', 'max:20'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lines.*' => ['array:product_id,unit,quantity,unit_purchase_cost,zero_cost_acknowledged,stock_status'],
            'lines.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.unit' => ['required', Rule::in(['pcs', 'kg'])],
            'lines.*.quantity' => ['required', 'string', 'max:20'],
            'lines.*.unit_purchase_cost' => ['required', 'string', 'max:20'],
            'lines.*.zero_cost_acknowledged' => ['sometimes', 'boolean'],
            'lines.*.stock_status' => ['required', Rule::in(['saleable', 'quarantined'])],
        ];
    }

    public function messages(): array
    {
        return [
            'supplier_id.*' => 'inventory.invalid_supplier', 'lines.*.product_id.*' => 'inventory.choose_item',
            'lines.*.quantity.*' => 'inventory.invalid_number', 'lines.*.unit_purchase_cost.*' => 'inventory.invalid_number',
            'received_date.*' => 'inventory.date_help', 'lines.*.unit.*' => 'inventory.invalid_unit',
        ];
    }

    public function rules(): array
    {
        return self::receiptRules() + ['lock_version' => [$this->routeIs('shop.receipts.update') ? 'required' : 'prohibited', 'integer', 'min:1']];
    }
}
