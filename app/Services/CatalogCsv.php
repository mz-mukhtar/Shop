<?php

namespace App\Services;

use App\Http\Requests\CatalogRequest;
use App\Models\Category;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Capabilities;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CatalogCsv
{
    public const HEADERS = ['sku', 'barcode', 'category_slug', 'name', 'description', 'unit', 'selling_price'];

    public function __construct(private CatalogService $catalog, private TenantContext $context, private PlanEligibility $plans, private Capabilities $access) {}

    public function preview(User $actor, UploadedFile $file): int
    {
        return $this->catalog->coordinated($actor, 'catalog.import', function (Tenant $tenant) use ($actor, $file): int {
            abort_unless($file->isValid() && $file->getSize() <= config('catalog.import_max_bytes'), 422, 'catalogui.csv_invalid');
            $contents = file_get_contents($file->getRealPath());
            if (! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
                throw ValidationException::withMessages(['file' => 'catalogui.csv_invalid']);
            }
            $stream = fopen('php://temp', 'w+');
            fwrite($stream, preg_replace('/\A\xEF\xBB\xBF/', '', $contents));
            rewind($stream);
            try {
                if (fgetcsv($stream, null, ',', '"', '') !== self::HEADERS) {
                    throw ValidationException::withMessages(['file' => 'catalogui.csv_headers']);
                }
                $rows = [];
                $errors = [];
                $seen = [];
                while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
                    if ($row === [null]) {
                        continue;
                    }
                    if (count($rows) >= config('catalog.import_max_rows')) {
                        throw ValidationException::withMessages(['file' => 'catalogui.csv_too_many']);
                    }
                    $number = count($rows) + 2;
                    $data = count($row) === count(self::HEADERS) ? array_combine(self::HEADERS, $row) : [];
                    $rows[] = $data;
                    try {
                        $normalized = $this->row($data);
                        foreach (array_filter([$normalized['sku'], $normalized['barcode']]) as $identifier) {
                            if (isset($seen[$identifier])) {
                                throw ValidationException::withMessages(['sku' => 'catalogui.identifier_taken']);
                            }
                            $seen[$identifier] = true;
                        }
                        $this->catalog->identifiers($normalized['sku'], $normalized['barcode']);
                    } catch (ValidationException $exception) {
                        $errors[] = ['row' => $number, 'fields' => array_keys($exception->errors()), 'message' => 'catalogui.csv_row_invalid'];
                    }
                }
                if ($rows === []) {
                    throw ValidationException::withMessages(['file' => 'catalogui.csv_empty']);
                }
                if ($this->plans->productCount($tenant) + count($rows) > $tenant->plan_snapshot_json['max_products']) {
                    $errors[] = ['row' => 0, 'fields' => [], 'message' => 'catalogui.capacity'];
                }

                return DB::table('catalog_imports')->insertGetId(['tenant_id' => $tenant->id, 'user_id' => $actor->id, 'session_version' => $actor->fresh()->session_version, 'status' => 'preview', 'rows_json' => json_encode($rows, JSON_THROW_ON_ERROR), 'errors_json' => json_encode($errors, JSON_THROW_ON_ERROR), 'expires_at' => now()->addMinutes(30), 'created_at' => now(), 'updated_at' => now()]);
            } finally {
                fclose($stream);
            }
        });
    }

    /** @return list<int> */
    public function commit(User $actor, int $id): array
    {
        return $this->catalog->coordinated($actor, 'catalog.import', function (Tenant $tenant) use ($actor, $id): array {
            $preview = $this->find($actor, $id, true);
            if ($preview->status === 'committed') {
                return json_decode($preview->product_ids_json, true, flags: JSON_THROW_ON_ERROR);
            }
            abort_if(now()->greaterThanOrEqualTo($preview->expires_at) || json_decode($preview->errors_json, true) !== [], 409, 'catalogui.csv_expired');
            $rows = json_decode($preview->rows_json, true, flags: JSON_THROW_ON_ERROR);
            $this->plans->assertProductCapacity($tenant, count($rows));
            $ids = [];
            foreach ($rows as $row) {
                $ids[] = $this->catalog->product($actor, $this->row($row))->id;
            }
            DB::table('catalog_imports')->where('tenant_id', $tenant->id)->where('id', $id)->update(['status' => 'committed', 'product_ids_json' => json_encode($ids, JSON_THROW_ON_ERROR), 'committed_at' => now(), 'updated_at' => now()]);

            return $ids;
        });
    }

    public function find(User $actor, int $id, bool $lock = false): object
    {
        $preview = DB::table('catalog_imports')->where('tenant_id', $this->context->requireId())->where('user_id', $actor->id)->where('id', $id)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($preview, 404);
        abort_unless((int) $preview->session_version === (int) $actor->fresh()->session_version, 403);

        return $preview;
    }

    /** @param array<string,string> $row @return array<string,mixed> */
    private function row(array $row): array
    {
        if (array_keys($row) !== self::HEADERS) {
            throw ValidationException::withMessages(['file' => 'catalogui.csv_headers']);
        }
        $category = $row['category_slug'] === '' ? null : Category::query()->where('slug', $row['category_slug'])->whereNull('archived_at')->first();
        if ($row['category_slug'] !== '' && ! $category) {
            throw ValidationException::withMessages(['category_slug' => 'catalogui.invalid_category']);
        }
        unset($row['category_slug']);
        $data = $row + ['category_id' => $category?->id];
        $data['sku'] = strtoupper(trim($data['sku']));
        $data['barcode'] = trim($data['barcode']) === '' ? null : strtoupper(trim($data['barcode']));

        return Validator::make($data, CatalogRequest::rulesFor('product'))->validate();
    }

    public function canExport(User $actor): bool
    {
        if ($this->access->allows($actor, 'catalog.import')) {
            return true;
        }
        $tenant = Tenant::query()->findOrFail($this->context->requireId());

        return $this->plans->expired($tenant) && $this->access->allows($actor, 'catalog.view') && $this->access->allows($actor, 'reports.export');
    }

    public static function safeCell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/\A[\s\pZ\x00-\x1f]*[=+\-@]/u', $text) || preg_match('/\A[\t\r\n]/', $text) ? "'".$text : $text;
    }
}
