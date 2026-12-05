<?php

/**
 * Khulna Turf one-page installer. Open https://YOUR-DOMAIN/install.php after uploading the release zip.
 * Needs the key written in INSTALL-KEY.txt (in the app folder, one level above this "public" folder).
 * Plain PHP on purpose: Laravel cannot start before it has a .env and a database.
 */

use App\Support\Installer;

error_reporting(E_ALL);
ini_set('display_errors', '0');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'");

$base = dirname(__DIR__);
if (! is_file($base.'/vendor/autoload.php')) {
    http_response_code(500);
    exit('The "vendor" folder is missing. Upload the release zip (not the source code).');
}
require $base.'/vendor/autoload.php';

$in = new Installer($base);
$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$post = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : [];
$errors = [];
$done = false;
$updated = null;

if ($in->key() === null) {
    http_response_code(500);
    exit('INSTALL-KEY.txt is missing from the app folder. Use the official release zip.');
}
$keyOk = $post !== [] && $in->keyOk((string) ($post['install_key'] ?? ''));
if ($post !== [] && ! $keyOk) {
    sleep(2);
    $errors['install_key'] = 'The install key is not correct. It is the text inside INSTALL-KEY.txt.';
}
if ($keyOk && ! $in->isInstalled() && ($post['do'] ?? '') === 'install') {
    $r = $in->run($post);
    $errors = $r['errors'];
    $done = $r['ok'];
}
if ($keyOk && $in->isInstalled() && ($post['do'] ?? '') === 'update') {
    $zips = $in->updateZips($_SERVER['DOCUMENT_ROOT'] ?? null);
    if ($zips !== []) {
        // step 1: put the uploaded zip's files over the app. The NEW code must then be started by a fresh request, so the database step is a second press.
        $r = $in->applyZip($zips[0]);
        $updated = ['ok' => $r['ok'], 'message' => $r['message'], 'files' => $r['ok'], 'version' => $r['version'] ?? null];
    } else {
        $updated = $in->update();
    }
}
$waitingZips = $in->isInstalled() ? $in->updateZips($_SERVER['DOCUMENT_ROOT'] ?? null) : [];
$installed = $in->isInstalled();
$reqs = $in->requirements();
$val = fn ($k, $d = '') => $h($post[$k] ?? $d);
$guessUrl = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? 'localhost');
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Install · Khulna Turf</title>
<style>
body{margin:0;background:#07140E;color:#F3F8F1;font:17px/1.5 system-ui,Arial,sans-serif}main{max-width:720px;margin:0 auto;padding:24px 16px 60px}
h1{font-size:32px;margin:.2em 0}h2{margin:1.4em 0 .4em;font-size:21px;color:#C8FF2E}.card{background:#0F2A1B;border:1px solid #1F4A31;border-radius:14px;padding:16px 18px;margin:14px 0}
label{display:block;margin:12px 0 4px;font-weight:600}input{width:100%;box-sizing:border-box;min-height:46px;font-size:17px;padding:0 12px;border-radius:10px;border:1.5px solid #2B5A3F;background:#0B1B13;color:#F3F8F1}
button{margin-top:18px;min-height:50px;padding:0 28px;border:0;border-radius:999px;background:#C8FF2E;color:#07140E;font-size:18px;font-weight:800;cursor:pointer}
.ok{color:#3BE07F}.bad{color:#FF8A8A}.err{color:#FF8A8A;font-size:15px;margin:4px 0 0}small,.muted{color:#B7C9BE}code{background:#0B1B13;padding:2px 6px;border-radius:6px;word-break:break-all}ul{list-style:none;padding:0}li{padding:3px 0}
</style></head><body><main>
<h1>Khulna Turf · Install</h1>
<?php if ($done) { ?>
  <div class="card"><h2>Done. The turf software is installed.</h2>
  <p><b>Last step:</b> in cPanel open <b>Cron Jobs</b>, add this ONE line (every minute), and save:</p>
  <p><code><?= $h($in->cronLine()) ?></code></p>
  <p>Then open <a style="color:#C8FF2E" href="/login">the login page</a>, sign in with the Owner login you just typed, and set the <b>void PIN</b> in Settings.</p>
  <p class="muted">This page is now locked. It can only be used again for updates, and only with the install key.</p></div>
<?php } elseif ($installed) { ?>
  <div class="card"><h2>Already installed</h2><p>Nothing to install. If you uploaded a new version of the software, press Update.</p>
  <?php if ($updated !== null && ! empty($updated['files'])) { ?><p class="ok"><b><?= $h($updated['message']) ?><?= $updated['version'] ? ' Version '.$h($updated['version']).'.' : '' ?></b><br>Now press Update <b>once more</b> to finish (the database step).</p>
  <?php } elseif ($updated !== null) { ?><p class="<?= $updated['ok'] ? 'ok' : 'bad' ?>"><b><?= $h($updated['ok'] ? 'Updated. The new version is ready.' : 'Update stopped: '.$updated['message']) ?></b></p><?php } ?>
  <?php if ($waitingZips !== []) { ?><p class="muted">Found an uploaded update: <code><?= $h(basename($waitingZips[0])) ?></code>. Press Update and its files are put in place.</p><?php } ?>
  <form method="post"><input type="hidden" name="do" value="update"><label for="k">Install key</label><input id="k" name="install_key" autocomplete="off" required>
  <?php if (isset($errors['install_key'])) { ?><p class="err"><?= $h($errors['install_key']) ?></p><?php } ?><button type="submit">Update</button></form></div>
<?php } else { ?>
  <div class="card"><h2>1. Is the hosting ready?</h2><ul>
  <?php foreach ($reqs as $r) { ?><li class="<?= $r['ok'] ? 'ok' : 'bad' ?>"><?= $r['ok'] ? '✔' : '✘' ?> <?= $h($r['label']) ?><?php if (! $r['ok']) { ?><br><small><?= $h($r['hint']) ?></small><?php } ?></li><?php } ?>
  </ul></div>
  <form method="post" class="card" autocomplete="off"><input type="hidden" name="do" value="install">
    <?php if (isset($errors['_'])) { ?><p class="bad"><b><?= $h($errors['_']) ?></b></p><?php } ?>
    <h2>2. Install key</h2><small>Open <code>INSTALL-KEY.txt</code> in the app folder (File Manager) and copy the text here.</small>
    <label for="install_key">Install key</label><input id="install_key" name="install_key" required><?php if (isset($errors['install_key'])) { ?><p class="err"><?= $h($errors['install_key']) ?></p><?php } ?>
    <h2>3. Database</h2><small>cPanel → MySQL Databases: make an empty database and a user, and add the user to the database (all privileges).</small>
    <label for="db_host">Host</label><input id="db_host" name="db_host" value="<?= $val('db_host', 'localhost') ?>">
    <label for="db_name">Database name</label><input id="db_name" name="db_name" value="<?= $val('db_name') ?>" required><?php if (isset($errors['db_name'])) { ?><p class="err"><?= $h($errors['db_name']) ?></p><?php } ?>
    <label for="db_user">Database user</label><input id="db_user" name="db_user" value="<?= $val('db_user') ?>" required>
    <label for="db_pass">Database password</label><input id="db_pass" name="db_pass" type="password">
    <h2>4. Site address</h2>
    <label for="app_url">Address (with https)</label><input id="app_url" name="app_url" value="<?= $val('app_url', $guessUrl) ?>" required><?php if (isset($errors['app_url'])) { ?><p class="err"><?= $h($errors['app_url']) ?></p><?php } ?>
    <h2>5. The Owner</h2>
    <label for="owner_name">Name</label><input id="owner_name" name="owner_name" value="<?= $val('owner_name') ?>" required>
    <label for="owner_login">Login (mobile number or email)</label><input id="owner_login" name="owner_login" value="<?= $val('owner_login') ?>" required>
    <label for="owner_password">Password (at least 8 characters)</label><input id="owner_password" name="owner_password" type="password" required><?php if (isset($errors['owner_password'])) { ?><p class="err"><?= $h($errors['owner_password']) ?></p><?php } ?>
    <label for="owner_password2">Password again</label><input id="owner_password2" name="owner_password2" type="password" required><?php if (isset($errors['owner_password2'])) { ?><p class="err"><?= $h($errors['owner_password2']) ?></p><?php } ?>
    <button type="submit">Install</button>
  </form>
<?php } ?>
</main></body></html>
