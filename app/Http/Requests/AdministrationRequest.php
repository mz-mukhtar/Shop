<?php

namespace App\Http\Requests;

use App\Models\SubscriptionPlan;
use App\Services\ShopAdministration;
use App\Support\Capabilities;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdministrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['email', 'owner_email'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => strtolower(trim($this->input($field)))]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $name = ['required', 'string', 'max:150'];
        $email = ['required', 'email:filter', 'max:254'];
        $plan = ['required', 'integer', Rule::in($this->routeIs('platform.shops.store', 'platform.shops.plan') ? SubscriptionPlan::offered()->modelKeys() : [])];
        $password = ['current_password' => ['required', 'string', 'current_password:web']];
        $ends = ['nullable', 'date', 'after:now'];
        $rules = match ($this->route()->getName()) {
            'platform.shops.store' => ['operation_key' => ['required', 'uuid'], 'name' => $name, 'address' => ['nullable', 'string', 'max:500'], 'slug' => ['nullable', 'string', 'max:100', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'], 'owner_name' => $name, 'owner_email' => $email, 'plan_id' => $plan, 'ends_at' => $ends, ...$password],
            'platform.shops.plan' => ['plan_id' => $plan, 'ends_at' => $ends, ...$password],
            'platform.shops.status' => ['status' => ['required', Rule::in(['active', 'suspended'])], ...$password],
            'platform.shops.invitation', 'shop.staff.invitation' => ['action' => ['required', Rule::in(['resend', 'cancel'])], ...$password],
            'shop.staff.store' => ['name' => $name, 'email' => $email, 'role' => ['required', Rule::in(ShopAdministration::STAFF_ROLES)], ...$password],
            'shop.staff.update' => ['name' => $name, 'phone' => ['nullable', 'string', 'max:40'], 'role' => ['required', Rule::in(['owner', ...ShopAdministration::STAFF_ROLES])], 'is_active' => ['required', 'boolean'], 'denied' => ['sometimes', 'array', 'list', 'max:60'], 'denied.*' => ['string', Rule::in(array_filter(array_keys(Capabilities::ROLES), fn (string $key): bool => ! str_starts_with($key, 'platform.')))], ...$password],
            'shop.settings.update' => ['name' => $name, 'description' => ['nullable', 'string', 'max:2000'], 'email' => ['nullable', 'email:filter', 'max:254'], 'phone' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:500'], 'working_hours' => ['nullable', 'array', 'max:7'], 'working_hours.*' => ['nullable', 'string', 'max:100'], 'confirm_public_contact' => ['sometimes', 'boolean'], 'publish_working_hours' => ['sometimes', 'boolean'], 'is_public_in_directory' => ['sometimes', 'boolean']],
            default => [],
        };
        foreach (['tenant_id', 'is_platform_admin', 'permissions_json', 'tax_mode', 'tax_rate', 'password', 'session_version'] as $key) {
            $rules[$key] = ['prohibited'];
        }
        if ($this->routeIs('shop.*')) {
            foreach (['plan_id', 'status', 'assignment_ends_at'] as $key) {
                $rules[$key] = ['prohibited'];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['plan_id.in' => 'adminui.plan_required', '*' => 'adminui.invalid_input', 'current_password.*' => 'adminui.password_required'];
    }

    protected function getRedirectUrl(): string
    {
        return $this->routeIs('platform.*')
            ? ($this->route('tenant') ? route('platform.shops.show', $this->route('tenant')) : route('platform.shops.create'))
            : ($this->routeIs('shop.settings.*') ? route('shop.settings') : route('shop.staff.index'));
    }
}
