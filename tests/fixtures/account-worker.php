<?php

use App\Mail\AccountRecoveryMail;
use App\Services\Auth\AccountLinks;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Mail;

require __DIR__.'/../bootstrap.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Mail::fake();
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
touch($input['ready']);
$deadline = microtime(true) + 15;
while (! is_file($input['start'])) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Account worker barrier timed out.');
    }
    usleep(1000);
    clearstatcache();
}
$links = $app->make(AccountLinks::class);
if ($input['action'] === 'reset') {
    $ok = $links->consumeReset($input['email'], $input['token'], 'Changed-Password-123');
} else {
    $links->sendReset($input['email']);
    $ok = Mail::sent(AccountRecoveryMail::class)->count() === 1;
}
echo json_encode(['ok' => $ok], JSON_THROW_ON_ERROR);
