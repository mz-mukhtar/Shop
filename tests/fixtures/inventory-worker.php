<?php

use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CashCheckout;
use App\Services\CustomerReturns;
use App\Services\InventoryService;
use App\Services\RetailLedger;
use App\Services\ShopAdministration;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
        throw new RuntimeException('Inventory barrier timed out.');
    }
    usleep(1000);
    clearstatcache();
}
try {
    $actor = User::findOrFail($data['actor']);
    if ($data['action'] === 'suspend') {
        $app->make(ShopAdministration::class)->status($actor, Tenant::findOrFail($data['tenant']), 'suspended');
    } else {
        $app->make(TenantContext::class)->runForUser($actor, function () use ($app, $data, $actor): void {
            if ($data['action'] === 'sale') {
                $app->make(CashCheckout::class)->post($actor, $data['payload']);
            } elseif ($data['action'] === 'refund') {
                $app->make(CustomerReturns::class)->act($actor, 'post', $data['target'], $data['payload']);
            } elseif ($data['action'] === 'revoke') {
                $app->make(CustomerReturns::class)->manage($actor, $data['key'], ['mode' => 'one', 'staff' => []]);
            } elseif ($data['action'] === 'withdraw') {
                $app->make(RetailLedger::class)->drawer($actor, 'cash.out', $data['payload']);
            } elseif ($data['action'] === 'close') {
                $app->make(RetailLedger::class)->drawer($actor, 'cash.close', $data['payload']);
            } elseif ($data['action'] === 'disable') {
                $app->make(ShopAdministration::class)->updateStaff($actor, Tenant::findOrFail($data['tenant']), User::findOrFail($data['target']), ['is_active' => false]);
            } elseif ($data['action'] === 'cancel') {
                $app->make(InventoryService::class)->cancel($actor, $data['receipt'], $data['version'], $data['key']);
            } elseif ($data['action'] === 'edit') {
                $app->make(InventoryService::class)->draft($actor, $data['payload'], $data['receipt'], $data['version']);
            } else {
                if ($data['action'] === 'fail') {
                    StockMovement::creating(fn () => throw new RuntimeException('Synthetic inventory failure'));
                }
                $app->make(InventoryService::class)->post($actor, $data['receipt'], $data['version'], $data['key']);
            }
        });
    }
    echo json_encode(['ok' => true, 'context' => $app->make(TenantContext::class)->get()]);
} catch (HttpException|ValidationException|ModelNotFoundException $exception) {
    echo json_encode(['ok' => false, 'status' => $exception instanceof HttpException ? $exception->getStatusCode() : ($exception instanceof ValidationException ? 422 : 404), 'context' => $app->make(TenantContext::class)->get()]);
} catch (RuntimeException $exception) {
    if ($exception->getMessage() !== 'Synthetic inventory failure') {
        throw $exception;
    }
    echo json_encode(['ok' => false, 'status' => 500, 'context' => $app->make(TenantContext::class)->get()]);
}
