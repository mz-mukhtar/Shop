<?php

use App\Models\Product;
use App\Models\User;
use App\Services\CatalogCsv;
use App\Services\CatalogService;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../bootstrap.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$data = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
touch($data['ready']);
$deadline = microtime(true) + 15;
while (! is_file($data['start'])) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Catalog barrier timed out.');
    }
    usleep(1000);
    clearstatcache();
}
try {
    $actor = User::findOrFail($data['actor']);
    $app->make(TenantContext::class)->runForUser($actor, function () use ($app, $data, $actor): void {
        $catalog = $app->make(CatalogService::class);
        if ($data['action'] === 'import') {
            $app->make(CatalogCsv::class)->commit($actor, $data['preview']);
        } elseif ($data['action'] === 'archive') {
            $catalog->lifecycle($actor, Product::findOrFail($data['product']), ['archived' => true, 'lock_version' => 1]);
        } else {
            $catalog->product($actor, $data['payload'], isset($data['product']) ? Product::findOrFail($data['product']) : null);
        }
    });
    echo json_encode(['ok' => true, 'context' => $app->make(TenantContext::class)->get()]);
} catch (HttpException|ValidationException $exception) {
    echo json_encode(['ok' => false, 'status' => $exception instanceof HttpException ? $exception->getStatusCode() : 422, 'context' => $app->make(TenantContext::class)->get()]);
}
