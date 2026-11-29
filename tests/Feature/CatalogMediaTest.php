<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogMediaTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('pixel.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAD0lEQVR4nGNgaHAAIQgFABQOAwFgC3rWAAAAAElFTkSuQmCC'));
    }

    private function setupProduct(): array
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $product = app(TenantContext::class)->runForUser($owner, fn () => Product::factory()->unpublished()->create());
        $this->withSession(['auth_version' => $owner->session_version])->actingAs($owner);

        return [$owner, $product];
    }

    public function test_image_is_reencoded_stored_privately_replaced_removed_and_published_only_when_eligible(): void
    {
        [$owner, $product] = $this->setupProduct();
        $url = '/shop/products/'.$product->id.'/image';
        $this->post($url, ['image' => $this->image(), 'lock_version' => 1])->assertRedirect();
        $path = DB::table('products')->value('image_path');
        $this->assertStringStartsWith('tenants/'.$owner->tenant_id.'/products/', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring(Storage::disk('local')->get($path))[2]);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/media/products/'.$product->id)->assertNotFound();
        DB::table('products')->where('id', $product->id)->update(['is_published_publicly' => true]);
        $this->get('/media/products/'.$product->id)->assertOk();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('shops.data.0.products.0.image_url', route('public.product-image', $product->id))->missing('shops.data.0.products.0.image_path'));
        $this->post($url, ['image' => $this->image(), 'lock_version' => 2])->assertRedirect();
        $next = DB::table('products')->value('image_path');
        $this->assertNotSame($path, $next);
        Storage::disk('local')->assertMissing($path);
        $this->delete($url, ['lock_version' => 3])->assertRedirect();
        Storage::disk('local')->assertMissing($next);
        $this->assertNull(DB::table('products')->value('image_path'));
    }

    public function test_unsafe_fake_oversized_corrupt_and_svg_files_are_rejected_without_metadata_changes(): void
    {
        [, $product] = $this->setupProduct();
        foreach ([UploadedFile::fake()->createWithContent('unsafe.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), UploadedFile::fake()->create('large.jpg', 2049, 'image/jpeg'), UploadedFile::fake()->createWithContent('broken.jpg', "\xff\xd8invalid"), UploadedFile::fake()->createWithContent('fake.png', '<?php echo "unsafe";')] as $file) {
            $this->postJson('/shop/products/'.$product->id.'/image', ['image' => $file, 'lock_version' => 1])->assertUnprocessable();
        }
        $this->assertNull(DB::table('products')->value('image_path'));
        $this->assertSame(1, (int) DB::table('products')->value('lock_version'));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_cross_tenant_image_read_replace_delete_and_private_publication_are_denied(): void
    {
        [$owner, $product] = $this->setupProduct();
        $this->post('/shop/products/'.$product->id.'/image', ['image' => $this->image(), 'lock_version' => 1])->assertRedirect();
        $other = User::factory()->owner()->create();
        $this->withSession(['auth_version' => $other->session_version])->actingAs($other);
        $this->get('/shop/products/'.$product->id.'/image')->assertNotFound();
        $this->postJson('/shop/products/'.$product->id.'/image', ['image' => $this->image(), 'lock_version' => 2])->assertNotFound();
        $this->deleteJson('/shop/products/'.$product->id.'/image', ['lock_version' => 2])->assertNotFound();
        DB::table('products')->where('id', $product->id)->update(['is_published_publicly' => true]);
        $owner->tenant->forceFill(['is_public_in_directory' => false])->save();
        $this->get('/media/products/'.$product->id)->assertNotFound();
        $owner->tenant->forceFill(['is_public_in_directory' => true, 'status' => 'suspended'])->save();
        $this->get('/media/products/'.$product->id)->assertNotFound();
    }

    public function test_processing_and_storage_fail_closed_and_do_not_replace_existing_media(): void
    {
        [, $product] = $this->setupProduct();
        $binary = config('catalog.image_binary');
        config(['catalog.image_binary' => '/unavailable/magick']);
        $this->postJson('/shop/products/'.$product->id.'/image', ['image' => $this->image(), 'lock_version' => 1])->assertUnprocessable()->assertJsonValidationErrors('image');
        config(['catalog.image_binary' => $binary]);
        Storage::shouldReceive('disk')->with('local')->andReturnSelf();
        Storage::shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('delete')->zeroOrMoreTimes();
        $this->postJson('/shop/products/'.$product->id.'/image', ['image' => $this->image(), 'lock_version' => 1])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->assertNull(DB::table('products')->value('image_path'));
        $this->assertSame(1, (int) DB::table('products')->value('lock_version'));
    }

    public function test_image_dimension_limits_expired_plans_and_arbitrary_stored_paths_are_rejected(): void
    {
        [$owner, $product] = $this->setupProduct();
        $chunk = fn (string $type, string $bytes): string => pack('N', strlen($bytes)).$type.$bytes.pack('N', crc32($type.$bytes));
        $bytes = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 3001, 1, 8, 2, 0, 0, 0)).$chunk('IDAT', gzcompress("\0".str_repeat("\0", 9003))).$chunk('IEND', '');
        $this->postJson('/shop/products/'.$product->id.'/image', ['image' => UploadedFile::fake()->createWithContent('wide.png', $bytes), 'lock_version' => 1])->assertUnprocessable();
        DB::table('products')->where('id', $product->id)->update(['is_published_publicly' => true, 'image_path' => '../../private-file']);
        $this->get('/shop/products/'.$product->id.'/image')->assertNotFound();
        $this->get('/media/products/'.$product->id)->assertNotFound();
        $owner->tenant->forceFill(['assignment_ends_at' => now()->subSecond()])->save();
        $this->get('/media/products/'.$product->id)->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_jpeg_webp_and_png_with_trailing_payload_are_reencoded_as_clean_png(): void
    {
        [, $product] = $this->setupProduct();
        $pngFile = $this->image();
        $files = [
            UploadedFile::fake()->createWithContent('sample.jpeg', base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/2wBDAQMDAwQDBAgEBAgQCwkLEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBD/wAARCAACAAIDAREAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAAB//EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAVAQEBAAAAAAAAAAAAAAAAAAAFCP/EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAMAwEAAhEDEQA/AAQImJ//2Q==')),
            UploadedFile::fake()->createWithContent('sample.webp', base64_decode('UklGRjQAAABXRUJQVlA4ICgAAABwAQCdASoCAAIAAgA0JaACdAFAAAD+8DhBhhME6/+fmf/wP/7p7gAA')),

            UploadedFile::fake()->createWithContent('polyglot.png', file_get_contents($pngFile->getRealPath()).'<?php malicious_payload ?>'),
        ];
        foreach ($files as $index => $file) {
            $this->post('/shop/products/'.$product->id.'/image', ['image' => $file, 'lock_version' => $index + 1])->assertRedirect()->assertSessionHasNoErrors();
            $bytes = Storage::disk('local')->get(DB::table('products')->value('image_path'));
            $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($bytes)[2]);
            $this->assertStringNotContainsString('malicious_payload', $bytes);
        }
    }
}
