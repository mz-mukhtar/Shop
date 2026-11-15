<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Throwable;

class ProductMedia
{
    public function __construct(private CatalogService $catalog) {}

    public function available(): bool
    {
        return is_string(config('catalog.image_binary')) && is_executable(config('catalog.image_binary'));
    }

    public function replace(User $actor, Product $product, UploadedFile $file, int $version): void
    {
        $newPath = null;
        try {
            $this->catalog->coordinated($actor, 'catalog.manage', function () use ($product, $file, $version, &$newPath): void {
                $current = Product::query()->lockForUpdate()->findOrFail($product->id);
                $this->catalog->version($current, ['lock_version' => $version]);
                abort_if($current->archived_at, 409, 'catalogui.archived_edit');
                $bytes = $this->sanitize($file);
                $newPath = 'tenants/'.$current->tenant_id.'/products/'.Str::uuid().'.png';
                if (! Storage::disk('local')->put($newPath, $bytes)) {
                    throw ValidationException::withMessages(['image' => 'catalogui.storage_failed']);
                }
                $oldPath = $current->image_path;
                $current->forceFill(['image_path' => $newPath, 'image_url' => null, 'lock_version' => $current->lock_version + 1])->save();
                DB::afterCommit(fn () => $this->cleanup($oldPath, (int) $current->tenant_id));
            });
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                $this->cleanup($newPath, (int) $product->tenant_id);
            }
            throw $exception;
        }
    }

    public function remove(User $actor, Product $product, int $version): void
    {
        $this->catalog->coordinated($actor, 'catalog.manage', function () use ($product, $version): void {
            $current = Product::query()->lockForUpdate()->findOrFail($product->id);
            $this->catalog->version($current, ['lock_version' => $version]);
            abort_if($current->archived_at, 409, 'catalogui.archived_edit');
            $oldPath = $current->image_path;
            $current->forceFill(['image_path' => null, 'image_url' => null, 'lock_version' => $current->lock_version + 1])->save();
            DB::afterCommit(fn () => $this->cleanup($oldPath, (int) $current->tenant_id));
        });
    }

    public function ownedPath(?string $path, int $tenantId): bool
    {
        return $path !== null && preg_match('~\Atenants/'.preg_quote((string) $tenantId, '~').'/products/[a-f0-9-]{36}\.png\z~', $path) === 1;
    }

    private function cleanup(?string $path, int $tenantId): void
    {
        if ($this->ownedPath($path, $tenantId) && ! DB::table('products')->where('tenant_id', $tenantId)->where('image_path', $path)->exists()) {
            try {
                Storage::disk('local')->delete($path);
            } catch (Throwable) {
                // Cleanup is best-effort after commit; a retained orphan must not roll back a successful edit.
            }
        }
    }

    private function sanitize(UploadedFile $file): string
    {
        if (! $this->available()) {
            throw ValidationException::withMessages(['image' => 'catalogui.media_unavailable']);
        }
        $info = $file->isValid() ? @getimagesize($file->getRealPath()) : false;
        $formats = [IMAGETYPE_PNG => ['image/png', 'png'], IMAGETYPE_JPEG => ['image/jpeg', 'jpeg'], IMAGETYPE_WEBP => ['image/webp', 'webp']];
        if (! $info || $file->getSize() > 2097152 || ! isset($formats[$info[2]])
            || $file->getMimeType() !== $formats[$info[2]][0] || $info[0] < 1 || $info[1] < 1
            || $info[0] > 3000 || $info[1] > 3000 || $info[0] * $info[1] > 4000000) {
            throw ValidationException::withMessages(['image' => 'catalogui.image_invalid']);
        }
        $process = new Process([config('catalog.image_binary'), '-limit', 'memory', '64MiB', '-limit', 'map', '64MiB', '-limit', 'disk', '0', '-limit', 'thread', '1', '-limit', 'time', '5', $formats[$info[2]][1].':-[0]', '-auto-orient', '-strip', '-resize', '1600x1600>', '-define', 'png:exclude-chunk=all', 'png:-']);
        $process->setInput(file_get_contents($file->getRealPath()));
        $process->setTimeout(8);
        try {
            $process->run();
            $bytes = $process->getOutput();
            $output = @getimagesizefromstring($bytes);
            if (! $process->isSuccessful() || strlen($bytes) > 10000000 || ! $output || $output[2] !== IMAGETYPE_PNG || max($output[0], $output[1]) > 1600) {
                throw new \RuntimeException('Invalid sanitized image.');
            }
        } catch (Throwable) {
            throw ValidationException::withMessages(['image' => 'catalogui.image_invalid']);
        }

        return $bytes;
    }
}
