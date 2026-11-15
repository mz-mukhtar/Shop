<?php

use App\Mail\AccountRecoveryMail;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\AccountLinks;
use App\Services\ShopAdministration;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../bootstrap.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Mail::fake();
$data = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
touch($data['ready']);
$deadline = microtime(true) + 15;
while (! is_file($data['start'])) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Administration barrier timed out.');
    }usleep(1000);
    clearstatcache();
}
try {
    $action = $data['action'];
    $admin = $app->make(ShopAdministration::class);
    if ($action === 'accept') {
        $ok = $app->make(AccountLinks::class)->consumeInvitation($data['email'], $data['token'], 'Accepted-Password-123');
    } elseif ($action === 'provision') {
        $actor = User::findOrFail($data['actor']);
        $tenant = $admin->provision($actor, $data['payload']);
        $ok = true;
    } else {
        $actor = User::findOrFail($data['actor']);
        $tenant = Tenant::findOrFail($data['tenant']);
        $app->make(TenantContext::class)->runForUser($actor, function () use ($action, $actor, $tenant, $data, $admin): void {
            if ($action === 'invite') {
                $admin->invite($actor, $tenant, ['name' => 'Race staff', 'email' => $data['email'], 'role' => 'cashier']);
            } else {
                $target = User::findOrFail($data['target']);
                $admin->updateStaff($actor, $tenant, $target, ['is_active' => false]);
            }
        });
        $ok = true;
    }
    echo json_encode(['ok' => $ok, 'mail_count' => Mail::sent(AccountRecoveryMail::class)->count(), 'context' => $app->make(TenantContext::class)->get()], JSON_THROW_ON_ERROR);
} catch (HttpException $exception) {
    echo json_encode(['ok' => false, 'status' => $exception->getStatusCode(), 'context' => $app->make(TenantContext::class)->get()], JSON_THROW_ON_ERROR);
}
