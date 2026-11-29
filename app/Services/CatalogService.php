<?php

namespace App\Services;

use App\Http\Requests\CatalogRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Capabilities;
use App\Support\Exact;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CatalogService
{
    public function __construct(private TenantContext $context, private Capabilities $access, private PlanEligibility $plans) {}

    /** @template T @param Closure(Tenant): T $operation @return T */
    public function coordinated(User $actor, string $capability, Closure $operation): mixed
    {
        return DB::transaction(function () use ($actor, $capability, $operation): mixed {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($this->context->requireId());
            abort_unless($this->access->allows($actor, $capability), 403);

            return $operation($tenant);
        }, 3);
    }

    /** @param array<string, mixed> $input */
    public function product(User $actor, array $input, ?Product $product = null): Product
    {
        return $this->coordinated($actor, 'catalog.manage', function (Tenant $tenant) use ($actor, $input, $product): Product {
            $current = $product ? Product::query()->lockForUpdate()->findOrFail($product->id) : null;
            $data = $this->validated('product', $input, $current !== null);
            if ($current) {
                $this->version($current, $data);
                abort_if($current->archived_at !== null, 409, 'catalogui.archived_edit');
            } else {
                $this->plans->assertProductCapacity($tenant);
            }
            foreach (['sku', 'barcode'] as $field) {
                $data[$field] = isset($data[$field]) && trim($data[$field]) !== '' ? strtoupper(trim($data[$field])) : null;
            }
            $this->identifiers($data['sku'], $data['barcode'], $current?->id);
            $category = empty($data['category_id']) ? null : Category::query()->find($data['category_id']);
            if (! empty($data['category_id']) && (! $category || ($category->archived_at && $current?->category_id !== $category->id))) {
                throw ValidationException::withMessages(['category_id' => 'catalogui.invalid_category']);
            }
            if (! in_array($data['unit'], ['pcs', 'kg'], true) && $data['unit'] !== $current?->unit) {
                throw ValidationException::withMessages(['unit' => 'catalogui.invalid_unit']);
            }
            if ($current && $data['unit'] !== $current->unit && ($current->batchItems()->exists() || $current->saleLines()->exists())) {
                throw ValidationException::withMessages(['unit' => 'catalogui.unit_history']);
            }
            $published = (bool) ($data['is_published_publicly'] ?? $current?->is_published_publicly ?? false);
            if ($published !== (bool) ($current?->is_published_publicly ?? false)) {
                abort_unless($this->access->allows($actor, 'catalog.publish', $current), 403);
            }
            $parameters = [];
            foreach ($data['specifications'] ?? [] as $specification) {
                if (preg_match('/cost|profit|margin|tenant|password|token/i', $specification['key'])) {
                    throw ValidationException::withMessages(['specifications' => 'catalogui.invalid_specs']);
                }
                $parameters[$specification['key']] = $specification['value'];
            }
            $record = $current ?? new Product;
            $record->fill(collect($data)->only(['name', 'sku', 'barcode', 'category_id', 'description', 'unit', 'selling_price'])->all());
            $record->selling_price_minor = Exact::parse($data['selling_price'], 2, Exact::MONEY_MAX);
            if (! $current) {
                $record->low_stock_threshold_milli = 0;
            }
            $record->is_published_publicly = $published;
            if (array_key_exists('specifications', $data)) {
                $storedParameters = $record->parameters_json ?? [];
                if (! is_array($storedParameters)) {
                    throw ValidationException::withMessages(['specifications' => 'catalogui.invalid_specs']);
                }
                $storedParameters['catalog_specs_v1'] = $parameters;
                $record->parameters_json = $storedParameters;
            }
            $record->lock_version = $current ? $current->lock_version + 1 : 1;
            $record->save();

            return $record;
        });
    }

    /** @param array<string, mixed> $input */
    public function directory(User $actor, string $kind, array $input, ?Model $resource = null): Model
    {
        $class = $kind === 'category' ? Category::class : Supplier::class;

        return $this->coordinated($actor, $kind === 'category' ? 'catalog.manage' : 'suppliers.manage', function () use ($class, $kind, $input, $resource): Model {
            $current = $resource ? $class::query()->lockForUpdate()->findOrFail($resource->id) : null;
            $data = $this->validated($kind, $input, $current !== null);
            if ($current) {
                $this->version($current, $data);
                abort_if($current->archived_at !== null, 409, 'catalogui.archived_edit');
            }
            if ($kind === 'category' && Category::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->when($current, fn (Builder $q) => $q->whereKeyNot($current->id))->exists()) {
                throw ValidationException::withMessages(['name' => 'catalogui.duplicate']);
            }
            $record = $current ?? new $class;
            $record->fill(collect($data)->except('lock_version')->all());
            if ($kind === 'category' && ! $current) {
                $record->slug = Str::substr(Str::slug($data['name']) ?: 'category', 0, 200).'-'.strtolower((string) Str::ulid());
            }
            $record->lock_version = $current ? $current->lock_version + 1 : 1;
            $record->save();

            return $record;
        });
    }

    /** @param array<string, mixed> $input */
    public function lifecycle(User $actor, Model $resource, array $input): void
    {
        $this->coordinated($actor, $resource instanceof Supplier ? 'suppliers.manage' : 'catalog.manage', function (Tenant $tenant) use ($resource, $input): void {
            $record = $resource::query()->lockForUpdate()->findOrFail($resource->id);
            $data = $this->validated('lifecycle', $input, true);
            $this->version($record, $data);
            if ($record instanceof Product && ! $data['archived']) {
                $this->plans->assertProductCapacity($tenant, 0);
            }
            $record->archived_at = $data['archived'] ? now() : null;
            if ($record instanceof Product) {
                $record->is_published_publicly = false;
            }
            $record->lock_version++;
            $record->save();
        });
    }

    public function setPublication(User $actor, Product $product, bool $published, int $version): void
    {
        $this->coordinated($actor, 'catalog.publish', function () use ($actor, $product, $published, $version): void {
            $current = Product::query()->lockForUpdate()->findOrFail($product->id);
            abort_unless($this->access->allows($actor, 'catalog.manage', $current), 403);
            $this->version($current, ['lock_version' => $version]);
            abort_if($current->archived_at !== null, 409, 'catalogui.archived_edit');
            $current->is_published_publicly = $published;
            $current->lock_version++;
            $current->save();
        });
    }

    public function identifiers(string $sku, ?string $barcode, ?int $except = null): void
    {
        $values = array_filter([$sku, $barcode], fn (?string $value): bool => $value !== null);
        if ($sku === $barcode || Product::query()->when($except, fn (Builder $q) => $q->whereKeyNot($except))->where(function (Builder $query) use ($values): void {
            foreach ($values as $value) {
                $query->orWhereRaw('UPPER(TRIM(sku)) = ?', [$value])->orWhereRaw('UPPER(TRIM(barcode)) = ?', [$value]);
            }
        })->exists()) {
            throw ValidationException::withMessages(['sku' => 'catalogui.identifier_taken', 'barcode' => 'catalogui.identifier_taken']);
        }
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private function validated(string $kind, array $data, bool $updating): array
    {
        return Validator::make($data, CatalogRequest::rulesFor($kind, $updating))->validate();
    }

    /** @param array<string,mixed> $data */
    public function version(Model $record, array $data): void
    {
        abort_unless((int) ($data['lock_version'] ?? 0) === (int) $record->lock_version, 409, 'catalogui.conflict');
    }
}
