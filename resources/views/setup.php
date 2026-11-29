<?php

use App\Services\BrowserInstallation;

/** @var BrowserInstallation $this */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$field = static function (string $label, string $name, string $type = 'text', string $value = '', string $autocomplete = 'off') use ($escape): void {
    echo '<label>'.$escape($label).'<input required type="'.$escape($type).'" name="'.$escape($name).'" autocomplete="'.$escape($autocomplete).'" value="'.$escape($value).'"></label>';
};
$titles = ['gate' => 'Welcome to shop setup', 'database' => 'Connect your database', 'mail' => 'Configure site and mail', 'inbox' => 'Confirm inbox delivery', 'admin' => 'Create the site administrator', 'ready' => 'Review and install', 'migrating' => 'Installing your shop', 'complete' => 'Your shop is ready'];
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $escape($titles[$stage]) ?> · EthioNext Shop</title>
<style>
*{box-sizing:border-box}body{margin:0;font:1rem/1.55 system-ui,sans-serif;background:#f5f4ec;color:#1c3229}header{background:#123e31;color:white;padding:1rem max(1rem,calc((100% - 52rem)/2));font-size:1.15rem;font-weight:700}main{width:min(100% - 2rem,40rem);margin:clamp(1rem,5vw,3rem) auto;background:white;border:1px solid #cdd6cb;border-top:5px solid #be842d;border-radius:1rem;padding:clamp(1.1rem,4vw,2rem)}h1{font-size:clamp(1.65rem,5vw,2.35rem);line-height:1.12;letter-spacing:-.035em}p{max-width:55ch}label{display:block;font-weight:600;margin: .85rem 0}input:not([type=checkbox]),select{display:block;width:100%;font:inherit;border:1px solid #839b8c;border-radius:.55rem;padding:.65rem;margin-top:.25rem}button,.action{display:inline-block;border:0;border-radius:.55rem;background:#15543d;color:white;padding:.8rem 1.1rem;font:inherit;font-weight:650;cursor:pointer;text-decoration:none}.secondary{background:#edf1e9;color:#173f30}button:focus-visible,a:focus-visible,input:focus-visible,select:focus-visible{outline:3px solid #a06418;outline-offset:2px}.alert{border-left:4px solid #953d29;padding:.75rem;background:#fff0e6}.pass{color:#175741}.grid{display:grid;gap:0 1rem}@media(min-width:36rem){.grid{grid-template-columns:1fr 1fr}}small{color:#52655b}li{overflow-wrap:anywhere}summary{cursor:pointer;padding:.7rem 0}
</style></head><body><header>EthioNext Shop</header><main>
<?php if ($stage !== 'complete') { ?><small>Site installation · <?= $escape(substr($this->release, 0, 12)) ?></small><?php } ?>
<h1><?= $escape($titles[$stage]) ?></h1>
<?php if ($error) { ?><p role="alert" class="alert"><?= $escape($error) ?></p><?php } ?>
<?php if ($stage === 'gate') { ?>
<p>Keep Directory Privacy enabled until the host checks are complete. Use cPanel File Manager to place your unique setup secret in the private application's <code>storage/app/setup-secret</code> with permissions <code>0600</code>.</p>
<details <?= in_array(false, $this->checks, true) ? 'open' : '' ?>><summary>Web PHP and release requirements</summary><ul>
<?php foreach ($this->checks as $item => $passed) { ?><li class="<?= $passed ? 'pass' : 'alert' ?>"><strong><?= $passed ? 'Ready' : 'Action required' ?></strong> · <?= $escape($item) ?></li><?php } ?></ul></details>
<?php if (in_array(false, $this->checks, true)) { ?><p>Check the domain’s PHP version, File Manager permissions and both copies of the public files. Ask your provider to enable ImageMagick with JPEG, PNG and WebP support and PHP process execution.</p><?php }
} ?>
<?php if ($stage === 'complete') { ?><p>The three reference plans and your administrator are ready. Sign in, request your verification code and open your inbox. Setup is now closed.</p><a class="action" href="/login">Sign in</a>
<p>Keep preproduction restricted. Verify provider TLS, private media, real inbox delivery, drawer reconciliation and recovery before admitting shops.</p>
<?php } elseif (! in_array(false, $this->checks, true)) { ?>
<form method="post" action="/setup"><input type="hidden" name="csrf" value="<?= $escape($_SESSION['csrf']) ?>"><input type="hidden" name="revision" value="<?= (int) ($this->state['revision'] ?? 0) ?>">
<?php if ($stage === 'gate') {
    $field('One-time setup secret', 'secret', 'password'); ?><button>Start setup</button>
<?php } elseif ($stage === 'database') { ?><p>Create an empty MariaDB 10.11 or 11.4 database in cPanel and assign its user to that database with the migration privileges.</p><div class="grid">
<?php $field('Database host', 'db_host', 'text', 'localhost');
    $field('Port', 'db_port', 'number', '3306'); ?></div>
<?php $field('Full prefixed database name', 'database');
    $field('Full database user', 'db_user');
    $field('Database password', 'db_password', 'password'); ?><button>Test database connection</button>
<?php } elseif ($stage === 'mail') { ?><p class="pass">Empty database verified · <?= $escape($this->state['engine']) ?></p>
<?php $field('Site name', 'site_name', 'text', 'EthioNext Shop');
    $field('Canonical HTTPS site URL', 'site_url', 'url', 'https://'.($_SERVER['HTTP_HOST'] ?? '')); ?>
<div class="grid"><?php $field('SMTP host', 'smtp_host');
    $field('SMTP port', 'smtp_port', 'number', '465'); ?></div>
<label>SMTP encryption<select name="mode"><option value="smtps">Implicit TLS (usually 465)</option><option value="smtp">Required STARTTLS (usually 587)</option></select></label>
<?php $field('SMTP username', 'smtp_user');
    $field('SMTP password', 'smtp_password', 'password');
    $field('Authorized sender address', 'sender', 'email');
    $field('Test recipient you can check', 'recipient', 'email'); ?><button>Send test email</button>
<?php } elseif ($stage === 'inbox') { ?><p>The SMTP server accepted the test email. Check the recipient’s inbox and spam folder for the setup delivery test. If it is missing, check your sender authorization or delivery log.</p><label><input type="checkbox" name="received" value="yes"> I received the test message</label><button>Continue</button> <button class="secondary" name="action" value="change">Change mail settings</button>
<?php } elseif ($stage === 'admin') { ?><p>This account manages the platform. It will verify its email address at first sign-in.</p>
<?php $field('Administrator name', 'name');
    $field('Administrator email', 'email', 'email');
    $field('Password', 'password', 'password', '', 'new-password');
    $field('Confirm password', 'password_confirmation', 'password', '', 'new-password'); ?><p>Use 12 or more characters, uppercase and lowercase letters, a number and a symbol.</p><button>Review installation</button>
<?php } elseif ($stage === 'ready') { ?><p>Install <strong><?= $escape($this->state['config']['app.name']) ?></strong> at <?= $escape($this->state['config']['app.url']) ?>. The empty database will receive the release migrations, Basic, Standard and Business plans, and one unverified site administrator.</p><button>Install shop</button>
<?php } elseif ($stage === 'migrating') { ?><p role="status">Applying the release in short steps. Keep this page open. If interrupted, reopen setup with the same operator and secret.</p><button>Continue installation</button>
<?php if (! $error) { ?><script nonce="<?= $escape($nonce) ?>">window.addEventListener('load',()=>setTimeout(()=>document.querySelector('form').requestSubmit(),150));</script><?php }
} ?>
</form><?php } ?></main></body></html>
