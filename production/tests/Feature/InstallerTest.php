<?php

namespace Tests\Feature;

use App\Support\Installer;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** The one-page installer against a REAL empty database, in a temporary copy of the app (never touches this checkout's .env). */
class InstallerTest extends TestCase
{
    private const DB = 'khulna_turf_install_test';

    private string $dir;

    private PDO $root;

    protected function setUp(): void
    {
        parent::setUp();
        $c = config('database.connections.'.config('database.default'));
        $this->root = new PDO("mysql:host={$c['host']};port={$c['port']}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->root->exec('DROP DATABASE IF EXISTS '.self::DB);
        $this->root->exec('CREATE DATABASE '.self::DB.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->dir = sys_get_temp_dir().'/kt-install-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        $src = base_path();
        foreach (['app', 'bootstrap', 'config', 'database', 'routes', 'resources', 'public', 'artisan', 'composer.json', '.env.example'] as $item) {
            shell_exec('cp -R '.escapeshellarg("{$src}/{$item}").' '.escapeshellarg($this->dir.'/'));
        }
        shell_exec('rm -f '.escapeshellarg($this->dir.'/bootstrap/cache').'/*.php');
        symlink("{$src}/vendor", $this->dir.'/vendor');
        foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $d) {
            mkdir($this->dir.'/'.$d, 0775, true);
        }
        file_put_contents($this->dir.'/INSTALL-KEY.txt', "secretkey1234567890secretkey1234567890\n");
    }

    protected function tearDown(): void
    {
        $this->root->exec('DROP DATABASE IF EXISTS '.self::DB);
        shell_exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function php(array $args, ?string $cwd = null): Process
    {
        $p = new Process([PHP_BINARY, ...$args], $cwd ?? $this->dir, null, null, 240);
        $p->setEnv(array_fill_keys(array_keys(getenv()), false) + ['PATH' => getenv('PATH')]);
        $p->run();

        return $p;
    }

    private function page(array $post = []): string
    {
        return $this->php([base_path('tests/Support/install_page.php'), $this->dir, json_encode($post)])->getOutput();
    }

    private function form(array $o = []): array
    {
        $c = config('database.connections.'.config('database.default'));

        return array_merge([
            'do' => 'install', 'install_key' => 'secretkey1234567890secretkey1234567890', 'db_host' => $c['host'], 'db_port' => (string) $c['port'], 'db_name' => self::DB,
            'db_user' => $c['username'], 'db_pass' => (string) $c['password'], 'app_url' => 'https://turf.example.test', 'owner_name' => 'Karim Owner',
            'owner_login' => '01712345678', 'owner_password' => 'Strong pass "1" $x', 'owner_password2' => 'Strong pass "1" $x',
        ], $o);
    }

    public function test_requirements_pass_here_and_a_bad_folder_or_version_is_reported_in_plain_words(): void
    {
        $i = new Installer($this->dir);
        $this->assertTrue($i->requirementsOk(), json_encode(array_filter($i->requirements(), fn ($r) => ! $r['ok'])));
        chmod($this->dir.'/storage/logs', 0555);
        if (! is_writable($this->dir.'/storage/logs')) { // (root can write anywhere; then there is nothing to check)
            $bad = array_values(array_filter($i->requirements(), fn ($r) => ! $r['ok']));
            $this->assertStringContainsString('storage/logs', $bad[0]['label']);
            $this->assertStringContainsString('Change Permissions', $bad[0]['hint']);
        }
        chmod($this->dir.'/storage/logs', 0775);
    }

    public function test_validation_and_the_env_file_text(): void
    {
        $i = new Installer($this->dir);
        $e = $i->validate($this->form(['app_url' => 'not a url', 'owner_password' => 'short', 'owner_password2' => 'other', 'db_name' => '', 'owner_login' => "a\nb"]));
        $this->assertEqualsCanonicalizing(['app_url', 'owner_password', 'owner_password2', 'db_name', 'owner_login'], array_keys($e));
        $this->assertSame([], $i->validate($this->form()));
        $text = $i->envText($this->form(), 'mariadb', 'base64:KEY');
        $this->assertStringContainsString("\nAPP_ENV=production\n", "\n".$text);
        $this->assertStringContainsString("\nAPP_DEBUG=false\n", "\n".$text);
        $this->assertStringContainsString("\nAPP_KEY=base64:KEY\n", "\n".$text);
        $this->assertStringContainsString("\nAPP_URL=https://turf.example.test\n", "\n".$text);
        $this->assertStringContainsString('OWNER_PASSWORD="Strong pass \"1\" \$x"', $text, 'special characters are quoted');
        $this->assertSame(1, preg_match_all('/^DB_DATABASE=/m', $text), 'each setting appears once');
    }

    public function test_the_database_check_gives_plain_messages(): void
    {
        $i = new Installer($this->dir);
        $c = config('database.connections.'.config('database.default'));
        $ok = $i->testDatabase($c['host'], (int) $c['port'], self::DB, $c['username'], (string) $c['password']);
        $this->assertNull($ok['error']);
        $this->assertContains($ok['driver'], ['mariadb', 'mysql']);
        $this->assertStringContainsString('wrong database name, user or password', $i->testDatabase($c['host'], (int) $c['port'], self::DB, 'nobody_here', 'nope')['error']);
        $this->assertNotNull($i->testDatabase($c['host'], (int) $c['port'], 'no_such_db_xyz', $c['username'], (string) $c['password'])['error']);
        $this->root->exec('CREATE TABLE '.self::DB.'.x (id INT)');
        $this->assertStringContainsString('not empty', $i->testDatabase($c['host'], (int) $c['port'], self::DB, $c['username'], (string) $c['password'])['error']);
    }

    public function test_the_page_needs_the_key_and_shows_the_requirements(): void
    {
        $html = $this->page();
        $this->assertStringContainsString('Is the hosting ready?', $html);
        $this->assertStringContainsString('PHP extension pdo_mysql', $html);
        $wrong = $this->page($this->form(['install_key' => 'wrong']));
        $this->assertStringContainsString('install key is not correct', $wrong);
        $this->assertFileDoesNotExist($this->dir.'/.env', 'nothing happens without the key');
        $this->assertSame(0, (int) $this->root->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = "'.self::DB.'"')->fetchColumn());
    }

    public function test_a_full_install_then_lock_then_health_then_update(): void
    {
        $html = $this->page($this->form());
        $this->assertStringContainsString('The turf software is installed', $html);
        $this->assertStringContainsString('artisan schedule:run', $html, 'the cron line is shown');
        $this->assertFileExists($this->dir.'/storage/app/installed.lock');

        // .env: production, debug off, no Owner password left behind anywhere
        $env = file_get_contents($this->dir.'/.env');
        $this->assertStringContainsString('APP_DEBUG=false', $env);
        $this->assertMatchesRegularExpression('/^APP_KEY=base64:.{40,}/m', $env);
        $this->assertStringNotContainsString('OWNER_PASSWORD', $env);
        foreach (glob($this->dir.'/bootstrap/cache/*.php') as $f) {
            $this->assertStringNotContainsString('Strong pass', file_get_contents($f), basename($f).' must not keep the password');
        }
        $this->assertStringNotContainsString('Strong pass', $html);

        // the database: all tables, the Owner (password hashed), the turf with 16 slots of prices
        $q = fn ($sql) => $this->root->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $this->assertGreaterThan(30, (int) $q('SELECT COUNT(*) c FROM information_schema.tables WHERE table_schema = "'.self::DB.'"')[0]['c']);
        $owner = $q('SELECT login, role, password FROM '.self::DB.'.users WHERE is_system = 0')[0];
        $this->assertSame(['01712345678', 'owner'], [$owner['login'], $owner['role']]);
        $this->assertStringStartsWith('$2y$', $owner['password']);
        $this->assertSame(1, (int) $q('SELECT COUNT(*) c FROM '.self::DB.'.turfs')[0]['c']);

        // locked: a second install is refused and nothing changes
        $again = $this->page($this->form(['owner_login' => '01999999999']));
        $this->assertStringContainsString('Already installed', $again);
        $this->assertSame(1, (int) $q('SELECT COUNT(*) c FROM '.self::DB.'.users WHERE is_system = 0')[0]['c']);
        $this->assertSame('01712345678', $q('SELECT login FROM '.self::DB.'.users WHERE is_system = 0')[0]['login']);

        // the installed app starts and reports its health (cron not yet run = the one expected FAIL)
        $pre = $this->php(['artisan', 'app:preflight']);
        $this->assertStringContainsString('[OK  ] Database', $pre->getOutput(), $pre->getOutput().$pre->getErrorOutput());
        $this->assertStringContainsString('[OK  ] Debug mode is off', $pre->getOutput());
        $this->assertStringContainsString('[FAIL] Cron', $pre->getOutput());
        $this->assertSame(1, $pre->getExitCode());
        $this->php(['artisan', 'schedule:run']);
        $pre = $this->php(['artisan', 'app:preflight']);
        $this->assertStringContainsString('[OK  ] Cron', $pre->getOutput(), $pre->getOutput());

        // an older update left a new permission without its row (found live, R74): the update step must add it back
        $lateId = (int) $q('SELECT id FROM '.self::DB.'.permissions WHERE `key` = "booking.late"')[0]['id'];
        $this->root->exec('DELETE FROM '.self::DB.'.role_permissions WHERE permission_id = '.$lateId);
        $this->root->exec('DELETE FROM '.self::DB.'.permissions WHERE id = '.$lateId);
        $this->assertSame(0, (int) $q('SELECT COUNT(*) c FROM '.self::DB.'.permissions WHERE `key` = "booking.late"')[0]['c']);

        // update mode: wrong key does nothing, right key runs the migrations again safely
        $this->assertStringNotContainsString('Updated.', $this->page(['do' => 'update', 'install_key' => 'nope']));
        $this->assertStringContainsString('Updated.', $this->page(['do' => 'update', 'install_key' => 'secretkey1234567890secretkey1234567890']));
        $this->assertSame(1, (int) $q('SELECT COUNT(*) c FROM '.self::DB.'.permissions WHERE `key` = "booking.late"')[0]['c'], 'Update adds the missing permission');
        $this->assertSame(1, (int) $q('SELECT COUNT(*) c FROM '.self::DB.'.role_permissions rp JOIN '.self::DB.'.permissions p ON p.id = rp.permission_id WHERE p.`key` = "booking.late" AND rp.role = "staff"')[0]['c'], 'and the Staff default for it');
    }

    public function test_an_uploaded_release_zip_is_put_over_the_app_without_touching_env_storage_or_the_key(): void
    {
        $this->page($this->form());
        $env = file_get_contents($this->dir.'/.env');
        file_put_contents($this->dir.'/storage/app/mydata.txt', 'customer photos live here');
        $zipPath = $this->dir.'/khulna-turf-v9.9.9.zip';
        $z = new \ZipArchive;
        $z->open($zipPath, \ZipArchive::CREATE);
        $r = 'khulna-turf/';
        $z->addFromString($r.'artisan', file_get_contents($this->dir.'/artisan'));
        $z->addFromString($r.'vendor/autoload.php', file_get_contents(base_path('vendor/autoload.php')));   // same content: vendor is a link to this checkout
        $z->addFromString($r.'public/index.php', file_get_contents($this->dir.'/public/index.php'));
        $z->addFromString($r.'VERSION', "9.9.9\n");
        $z->addFromString($r.'resources/new-in-zip.txt', 'hello');
        $z->addFromString($r.'.env', 'APP_KEY=stolen');
        $z->addFromString($r.'INSTALL-KEY.txt', 'a-different-key-that-must-not-replace-the-old-one');
        $z->addFromString($r.'storage/app/mydata.txt', 'OVERWRITTEN');
        $z->addFromString($r.'../evil.txt', 'x');
        $z->addFromString('other-folder/evil2.txt', 'x');
        $z->addFromString($r.'public/install.php', file_get_contents($this->dir.'/public/install.php')."\n// updated\n");
        $z->close();
        $key = 'secretkey1234567890secretkey1234567890';

        // a wrong key does nothing
        $this->assertStringNotContainsString('New files are in', $this->page(['do' => 'update', 'install_key' => 'nope']));
        $this->assertFileExists($zipPath);
        $this->assertStringContainsString('Found an uploaded update', $this->page());

        $html = $this->page(['do' => 'update', 'install_key' => $key]);
        $this->assertStringContainsString('New files are in', $html);
        $this->assertStringContainsString('Version 9.9.9', $html);
        $this->assertStringContainsString('once more', $html);
        $this->assertSame('hello', file_get_contents($this->dir.'/resources/new-in-zip.txt'));
        $this->assertSame($env, file_get_contents($this->dir.'/.env'), '.env is never replaced');
        $this->assertSame($key, trim(file_get_contents($this->dir.'/INSTALL-KEY.txt')), 'the install key is kept');
        $this->assertSame('customer photos live here', file_get_contents($this->dir.'/storage/app/mydata.txt'), 'storage is never touched');
        $this->assertFileDoesNotExist(dirname($this->dir).'/evil.txt');
        $this->assertFileDoesNotExist($this->dir.'/other-folder/evil2.txt');
        $this->assertStringContainsString('// updated', file_get_contents($this->dir.'/public/install.php'), 'the installer page itself is updated last');
        $this->assertFileDoesNotExist($zipPath, 'the zip is deleted after use');

        // second press: no zip left, so it runs the database step with the new code
        $this->assertStringContainsString('Updated.', $this->page(['do' => 'update', 'install_key' => $key]));
    }

    public function test_something_that_is_not_a_release_zip_is_refused(): void
    {
        $this->page($this->form());
        $zipPath = $this->dir.'/khulna-turf-v1.zip';
        $z = new \ZipArchive;
        $z->open($zipPath, \ZipArchive::CREATE);
        $z->addFromString('hello.txt', 'not a release');
        $z->close();
        $html = $this->page(['do' => 'update', 'install_key' => 'secretkey1234567890secretkey1234567890']);
        $this->assertStringContainsString('not a Khulna Turf release zip', $html);
        $this->assertFileDoesNotExist($this->dir.'/hello.txt');
    }

    public function test_a_wrong_database_leaves_nothing_behind_and_can_be_retried(): void
    {
        $bad = $this->page($this->form(['db_pass' => 'definitely-wrong', 'db_user' => 'nobody_here']));
        $this->assertStringContainsString('wrong database name, user or password', $bad);
        $this->assertFileDoesNotExist($this->dir.'/.env');
        $this->assertFileDoesNotExist($this->dir.'/storage/app/installed.lock');
        $this->assertStringContainsString('The turf software is installed', $this->page($this->form()));
    }

    public function test_the_cron_line_names_the_php_command_the_app_folder_and_the_scheduler(): void
    {
        $i = new Installer($this->dir);
        $line = $i->cronLine();
        $this->assertStringStartsWith('* * * * * ', $line);
        $this->assertStringContainsString($this->dir.'/artisan schedule:run', $line);
        $this->assertStringEndsWith('>> /dev/null 2>&1', $line);
        $this->assertContains('/usr/local/lsws/lsphp83/bin/php', Installer::PHP_CLI_CANDIDATES, 'LiteSpeed hosts (Hostnin) are known');
        $php = $i->phpCli();
        $this->assertTrue($php === PHP_BINARY || in_array($php, Installer::PHP_CLI_CANDIDATES, true));
    }
}
