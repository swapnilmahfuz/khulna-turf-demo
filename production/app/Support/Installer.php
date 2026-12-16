<?php

namespace App\Support;

use Illuminate\Contracts\Console\Kernel;
use PDO;
use PDOException;

/**
 * The one-page installer (public/install.php). It runs BEFORE Laravel can start (no .env, no key, no database yet),
 * so this class uses plain PHP only until the very last step, where it starts the application once to run the migrations.
 * Safety: it needs the secret in INSTALL-KEY.txt (put into the release zip, outside the web folder) and locks itself
 * (storage/app/installed.lock) when it is done.
 */
class Installer
{
    public const MIN_PHP = '8.3.0';

    public const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'fileinfo'];

    public function __construct(private string $base, private ?string $envPath = null, private ?string $lockPath = null)
    {
        $this->base = rtrim($base, '/\\');
        $this->envPath ??= $this->base.'/.env';
        $this->lockPath ??= $this->base.'/storage/app/installed.lock';
    }

    public function isInstalled(): bool
    {
        return is_file($this->lockPath);
    }

    public function key(): ?string
    {
        $f = $this->base.'/INSTALL-KEY.txt';

        return is_file($f) ? trim((string) file_get_contents($f)) : null;
    }

    public function keyOk(string $given): bool
    {
        $k = $this->key();

        return $k !== null && $k !== '' && hash_equals($k, trim($given));
    }

    /** @return array<int,array{label:string,ok:bool,hint:string}> */
    public function requirements(): array
    {
        $rows = [['label' => 'PHP '.self::MIN_PHP.' or newer (now '.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, self::MIN_PHP, '>='), 'hint' => 'cPanel → MultiPHP Manager → choose PHP 8.3 or 8.4 for this domain.']];
        foreach (self::EXTENSIONS as $ext) {
            $rows[] = ['label' => "PHP extension {$ext}", 'ok' => extension_loaded($ext), 'hint' => 'cPanel → Select PHP Version → Extensions → tick '.$ext.'.'];
        }
        foreach (['storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache', 'public/uploads'] as $dir) {
            $rows[] = ['label' => "Folder {$dir} is writable", 'ok' => is_dir($this->base.'/'.$dir) && is_writable($this->base.'/'.$dir), 'hint' => 'File Manager → right-click the folder → Change Permissions → 755 (or 775).'];
        }
        $rows[] = ['label' => 'The app folder can create the .env file', 'ok' => is_file($this->envPath) ? is_writable($this->envPath) : is_writable(dirname($this->envPath)), 'hint' => 'The app folder must be writable by your hosting account.'];
        $rows[] = ['label' => 'Packages folder (vendor) is present', 'ok' => is_file($this->base.'/vendor/autoload.php'), 'hint' => 'Upload the release zip (it contains vendor), not the source code.'];

        return $rows;
    }

    public function requirementsOk(): bool
    {
        foreach ($this->requirements() as $r) {
            if (! $r['ok']) {
                return false;
            }
        }

        return true;
    }

    /** @return array{error:?string,driver:string} */
    public function testDatabase(string $host, int $port, string $name, string $user, string $pass): array
    {
        try {
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $tables = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
            if ($tables > 0) {
                return ['error' => 'This database is not empty. Create a new empty database for the turf.', 'driver' => ''];
            }

            return ['error' => null, 'driver' => stripos($version, 'mariadb') !== false ? 'mariadb' : 'mysql'];
        } catch (PDOException $e) {
            return ['error' => 'Cannot connect to the database: '.$this->plainDbError($e->getMessage()), 'driver' => ''];
        }
    }

    private function plainDbError(string $m): string
    {
        return match (true) {
            str_contains($m, 'Access denied') => 'wrong database name, user or password, or the user is not added to this database.',
            str_contains($m, 'Unknown database') => 'this database name does not exist.',
            str_contains($m, 'getaddrinfo') || str_contains($m, 'Connection refused') => 'wrong host. On cPanel it is usually localhost.',
            default => mb_substr($m, 0, 160),
        };
    }

    /** @return array<string,string> field => message */
    public function validate(array $in): array
    {
        $e = [];
        foreach (['app_url' => 'Site address', 'db_name' => 'Database name', 'db_user' => 'Database user', 'owner_name' => 'Owner name', 'owner_login' => 'Owner login'] as $k => $label) {
            if (trim((string) ($in[$k] ?? '')) === '') {
                $e[$k] = "{$label} is needed.";
            }
        }
        if (! preg_match('#^https?://[A-Za-z0-9.-]+(:\d+)?(/.*)?$#', trim((string) ($in['app_url'] ?? '')))) {
            $e['app_url'] = 'The site address must look like https://app.yourdomain.com';
        }
        if (strlen((string) ($in['owner_password'] ?? '')) < 8) {
            $e['owner_password'] = 'The Owner password needs at least 8 characters.';
        }
        if (($in['owner_password'] ?? '') !== ($in['owner_password2'] ?? '')) {
            $e['owner_password2'] = 'The two passwords are not the same.';
        }
        foreach (['db_host', 'db_name', 'db_user', 'db_pass', 'owner_name', 'owner_login', 'app_url'] as $k) {
            if (preg_match('/[\r\n\0]/', (string) ($in[$k] ?? ''))) {
                $e[$k] = 'This value has a character that is not allowed.';
            }
        }

        return $e;
    }

    /** The .env text: .env.example with the real values (a fresh APP_KEY, production mode, debug off). */
    public function envText(array $in, string $driver, string $key): string
    {
        $example = file_get_contents($this->base.'/.env.example');
        $values = [
            'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_KEY' => $key, 'APP_URL' => rtrim(trim($in['app_url']), '/'),
            'DB_CONNECTION' => $driver, 'DB_HOST' => trim($in['db_host'] ?: 'localhost'), 'DB_PORT' => (string) ((int) ($in['db_port'] ?? 3306) ?: 3306),
            'DB_DATABASE' => trim($in['db_name']), 'DB_USERNAME' => trim($in['db_user']), 'DB_PASSWORD' => (string) $in['db_pass'],
            'OWNER_NAME' => trim($in['owner_name']), 'OWNER_LOGIN' => trim($in['owner_login']), 'OWNER_PASSWORD' => (string) $in['owner_password'],
            'LOG_LEVEL' => 'warning',
        ];
        $lines = preg_split('/\r?\n/', rtrim($example)) ?: [];
        $seen = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^#?\s*([A-Z0-9_]+)=/', $line, $m) && isset($values[$m[1]]) && ! isset($seen[$m[1]])) {
                $lines[$i] = $m[1].'='.$this->quote($values[$m[1]]);
                $seen[$m[1]] = true;
            }
        }
        foreach ($values as $k => $v) {
            if (! isset($seen[$k])) {
                $lines[] = $k.'='.$this->quote($v);
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function quote(string $v): string
    {
        return preg_match('/^[A-Za-z0-9_.:\/@+=\-]*$/', $v) ? $v : '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $v).'"';
    }

    /**
     * Do the install: check, write .env, start the app once, run the migrations and seeders, optimise, lock.
     *
     * @return array{ok:bool,errors:array<string,string>,message?:string}
     */
    public function run(array $in): array
    {
        if ($this->isInstalled()) {
            return ['ok' => false, 'errors' => ['_' => 'This site is already installed.']];
        }
        if (! $this->requirementsOk()) {
            return ['ok' => false, 'errors' => ['_' => 'Some requirements are not met. Fix the red items first.']];
        }
        $errors = $this->validate($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $in['db_host'] = trim((string) ($in['db_host'] ?? '')) ?: 'localhost';
        $db = $this->testDatabase($in['db_host'], (int) ($in['db_port'] ?? 3306) ?: 3306, trim($in['db_name']), trim($in['db_user']), (string) $in['db_pass']);
        if ($db['error'] !== null) {
            return ['ok' => false, 'errors' => ['db_name' => $db['error']]];
        }
        $text = $this->envText($in, $db['driver'], 'base64:'.base64_encode(random_bytes(32)));
        if (file_put_contents($this->envPath, $text, LOCK_EX) === false) {
            return ['ok' => false, 'errors' => ['_' => 'Could not write the .env file.']];
        }
        @chmod($this->envPath, 0600);
        try {
            $this->bootAndMigrate($text);
        } catch (\Throwable $e) {
            @unlink($this->envPath); // nothing half-installed: the Owner can fix the problem and press Install again

            return ['ok' => false, 'errors' => ['_' => 'The database setup stopped: '.mb_substr($e->getMessage(), 0, 300)]];
        }
        file_put_contents($this->lockPath, date('c')."\n");

        return ['ok' => true, 'errors' => []];
    }

    /** Release zips (khulna-turf-v*.zip) lying in the app folder, its public folder, the folder above it or the web root. Newest first. */
    public function updateZips(?string $docRoot = null): array
    {
        $dirs = array_unique(array_filter([$this->base, $this->base.'/public', dirname($this->base), $docRoot]));
        $found = [];
        foreach ($dirs as $d) {
            foreach (glob(rtrim($d, '/\\').'/khulna-turf-v*.zip') ?: [] as $f) {
                if (is_file($f)) {
                    $found[$f] = (int) filemtime($f);
                }
            }
        }
        arsort($found);

        return array_keys($found);
    }

    /**
     * Put the files of an uploaded release zip over the app, WITHOUT touching .env, INSTALL-KEY.txt or storage (your data).
     * Safe by design: only this installer's key holder can reach it; every name inside is checked; nothing outside the app folder is written.
     *
     * @return array{ok:bool,message:string,version?:string}
     */
    public function applyZip(string $zipPath): array
    {
        if (! class_exists(\ZipArchive::class)) {
            return ['ok' => false, 'message' => 'The server cannot open zip files (PHP zip extension).'];
        }
        $zip = new \ZipArchive;
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'message' => 'The zip file cannot be opened. Upload it again.'];
        }
        @set_time_limit(300);
        $root = 'khulna-turf/';
        foreach (['artisan', 'vendor/autoload.php', 'public/index.php', 'VERSION'] as $must) {
            if ($zip->locateName($root.$must) === false) {
                $zip->close();

                return ['ok' => false, 'message' => 'This is not a Khulna Turf release zip (missing '.$must.').'];
            }
        }
        $skip = fn (string $rel): bool => $rel === '.env' || $rel === 'INSTALL-KEY.txt' || str_starts_with($rel, 'storage/') || $rel === 'storage' || str_starts_with($rel, 'bootstrap/cache/');
        $last = null;
        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (! str_starts_with($name, $root) || str_contains($name, '..') || str_contains($name, '\\') || str_contains($name, "\0")) {
                continue;
            }
            $rel = substr($name, strlen($root));
            if ($rel === '' || $skip($rel)) {
                continue;
            }
            $target = $this->base.'/'.$rel;
            if (str_ends_with($rel, '/')) {
                is_dir($target) || @mkdir($target, 0755, true);

                continue;
            }
            if ($rel === 'public/install.php') {
                $last = $i;      // this very page is replaced at the end

                continue;
            }
            is_dir(dirname($target)) || @mkdir(dirname($target), 0755, true);
            $data = $zip->getFromIndex($i);
            if ($data === false || file_put_contents($target, $data) === false) {
                $zip->close();

                return ['ok' => false, 'message' => 'Could not write '.$rel.'. Check the folder permissions and press Update again.'];
            }
            $count++;
        }
        if ($last !== null) {
            file_put_contents($this->base.'/public/install.php', $zip->getFromIndex($last));
        }
        $version = trim((string) $zip->getFromName($root.'VERSION'));
        $zip->close();
        @unlink($zipPath);   // the zip must not stay in a web folder

        return ['ok' => true, 'message' => "New files are in ({$count} files).", 'version' => $version];
    }

    /** Update after a new zip was uploaded: run the new migrations, add any new permissions (R74: this step was missing, so a new permission never got its row), and rebuild the caches. Needs the install key. */
    public function update(): array
    {
        try {
            $this->callArtisan(['migrate' => ['--force' => true], 'db:seed' => ['--class' => 'Database\\Seeders\\PermissionSeeder', '--force' => true], 'optimize:clear' => [], 'optimize' => []]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => mb_substr($e->getMessage(), 0, 300)];
        }

        return ['ok' => true, 'message' => 'Updated.'];
    }

    private function bootAndMigrate(string $envText): void
    {
        // real environment variables win over the .env file, so the settings are certain to be the ones just typed
        foreach (preg_split('/\r?\n/', $envText) as $line) {
            if (preg_match('/^([A-Z0-9_]+)=(.*)$/', $line, $m)) {
                $v = $m[2];
                if (strlen($v) >= 2 && $v[0] === '"') {
                    $v = stripcslashes(substr($v, 1, -1));
                }
                putenv($m[1].'='.$v);
                $_ENV[$m[1]] = $_SERVER[$m[1]] = $v;
            }
        }
        $this->callArtisan(['migrate' => ['--force' => true], 'db:seed' => ['--force' => true]]);
        // the Owner's first password is only needed once: take it out of .env (and of the caches) before they are built
        $clean = preg_replace('/^OWNER_PASSWORD=.*\R?/m', '', $envText);
        file_put_contents($this->envPath, $clean, LOCK_EX);
        putenv('OWNER_PASSWORD');
        unset($_ENV['OWNER_PASSWORD'], $_SERVER['OWNER_PASSWORD']);
        $this->callArtisan(['optimize' => []]);
    }

    /** @param array<string,array<string,mixed>> $commands */
    private function callArtisan(array $commands): void
    {
        chdir($this->base);
        require_once $this->base.'/vendor/autoload.php';
        $app = require $this->base.'/bootstrap/app.php';
        $kernel = $app->make(Kernel::class);
        $kernel->bootstrap();
        foreach ($commands as $cmd => $args) {
            $code = $kernel->call($cmd, $args);
            if ($code !== 0) {
                throw new \RuntimeException("{$cmd} failed: ".trim($kernel->output()));
            }
        }
    }

    /** Where a command-line PHP 8.3 / 8.4 usually lives on the hosts we know (cPanel, LiteSpeed panels such as Hostnin). First one that exists wins. */
    public const PHP_CLI_CANDIDATES = [
        '/opt/cpanel/ea-php84/root/usr/bin/php', '/opt/cpanel/ea-php83/root/usr/bin/php',
        '/usr/local/lsws/lsphp84/bin/php', '/usr/local/lsws/lsphp83/bin/php',
    ];

    public function phpCli(): string
    {
        foreach (self::PHP_CLI_CANDIDATES as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return PHP_BINARY ?: 'php';   // the panel's own cron screen shows the right path: use that if this one does not work
    }

    /** The cron line the Owner pastes into the hosting panel's Cron Jobs screen. */
    public function cronLine(): string
    {
        return "* * * * * {$this->phpCli()} {$this->base}/artisan schedule:run >> /dev/null 2>&1";
    }
}
