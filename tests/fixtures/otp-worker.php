<?php

use App\Services\OtpService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Exceptions\ThrottleRequestsException;

require __DIR__.'/../bootstrap.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['ethionext.otp.delivery' => 'email', 'ethionext.otp.max_attempts' => 3]);
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
touch($input['ready']);
while (! is_file($input['start'])) {
    usleep(1000);
}
try {
    $service = $app->make(OtpService::class);
    $result = $input['action'] === 'send'
        ? $service->generate($input['target'])['ok']
        : $service->verify($input['target'], $input['code']);
    echo json_encode(['result' => $result], JSON_THROW_ON_ERROR);
} catch (ThrottleRequestsException) {
    echo json_encode(['status' => 429], JSON_THROW_ON_ERROR);
}
