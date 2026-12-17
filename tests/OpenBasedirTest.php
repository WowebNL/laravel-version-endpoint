<?php

declare(strict_types=1);

namespace Woweb\VersionEndpoint\Tests;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Woweb\VersionEndpoint\Support\LocalFile;

/**
 * The endpoint on a host that restricts file access with open_basedir.
 *
 * open_basedir can only be tightened at runtime and never loosened again, so
 * every test here runs in its own process. The allowed paths are the package
 * itself (vendor, the testbench skeleton and the tests) and the temp directory,
 * which keeps the application booting and the version file fixture readable,
 * while anything under /etc falls outside.
 */
class OpenBasedirTest extends TestCase
{
    #[Test]
    #[RunInSeparateProcess]
    public function it_leaves_out_an_os_release_file_outside_open_basedir_and_keeps_the_rest(): void
    {
        $this->signingKeypair();
        $this->useVersionFile([
            'git_tag' => 'v1.2.3',
            'git_sha' => 'abc123def456',
            'branch' => 'main',
            'nodejs' => '22.1.0',
            'deployed_at' => '2026-07-08T10:00:00+00:00',
        ]);
        $this->withoutEngines();
        config(['version-endpoint.os_release_path' => '/etc/os-release']);

        $this->restrictToPackageAndTemp();

        $this->getJson('/__version', $this->signedHeaders())
            ->assertOk()
            ->assertJson([
                'php' => PHP_VERSION,
                'git_tag' => 'v1.2.3',
                'git_sha' => 'abc123def456',
                'branch' => 'main',
                'app_env' => 'testing',
                'deployed_at' => '2026-07-08T10:00:00+00:00',
            ])
            ->assertJsonPath('runtimes', ['nodejs' => '22.1.0']);
    }

    #[Test]
    #[RunInSeparateProcess]
    public function it_still_reports_an_os_release_link_whose_target_is_allowed(): void
    {
        // open_basedir checks the resolved target, so a link from /etc into an
        // allowed directory stays readable even though /etc itself is not.
        $target = is_link('/etc/os-release') ? realpath('/etc/os-release') : false;

        if ($target === false) {
            $this->markTestSkipped('/etc/os-release is not a link on this system.');
        }

        $osRelease = parse_ini_file($target) ?: [];
        $id = $osRelease['ID'] ?? null;
        $version = $osRelease['VERSION_ID'] ?? null;

        if (! is_string($id) || $id === '' || ! is_string($version) || $version === '') {
            $this->markTestSkipped('/etc/os-release carries no ID and VERSION_ID on this system.');
        }

        $this->signingKeypair();
        $this->withoutEngines();
        config(['version-endpoint.os_release_path' => '/etc/os-release']);

        $this->restrictToPackageAndTemp(dirname($target));

        $this->getJson('/__version', $this->signedHeaders())
            ->assertOk()
            ->assertJsonPath('runtimes', [$id => $version]);
    }

    #[Test]
    #[RunInSeparateProcess]
    public function it_reports_null_git_fields_for_a_version_file_outside_open_basedir(): void
    {
        $this->signingKeypair();
        $this->withoutEngines();
        config([
            'version-endpoint.version_file' => '/etc/version-endpoint-test/version.json',
            'version-endpoint.os_release_path' => '',
        ]);

        $this->restrictToPackageAndTemp();

        $this->getJson('/__version', $this->signedHeaders())
            ->assertOk()
            ->assertJson(['git_tag' => null, 'git_sha' => null, 'branch' => null, 'deployed_at' => null])
            ->assertJsonPath('runtimes', []);
    }

    #[Test]
    #[RunInSeparateProcess]
    public function it_reads_nothing_outside_open_basedir_without_raising_an_error(): void
    {
        $this->restrictToPackageAndTemp();

        $raised = [];
        set_error_handler(static function (int $level, string $message) use (&$raised): bool {
            $raised[] = $message;

            return true;
        });

        try {
            $this->assertNull(LocalFile::contents('/etc/os-release'));
            $this->assertNull(LocalFile::sha256('/etc/os-release'));
            $this->assertSame([], LocalFile::iniValues('/etc/os-release'));
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $raised);
    }

    /** Keep the database and cache lookups out of the payload under test. */
    private function withoutEngines(): void
    {
        config([
            'version-endpoint.runtimes.database' => false,
            'version-endpoint.runtimes.cache' => false,
        ]);
    }

    /**
     * Restrict file access to the package, the temp directory and any extra
     * directories for the rest of this process.
     */
    private function restrictToPackageAndTemp(string ...$extra): void
    {
        $allowed = implode(PATH_SEPARATOR, [dirname(__DIR__), sys_get_temp_dir(), ...$extra]);

        $this->assertNotFalse(ini_set('open_basedir', $allowed));
        $this->assertSame($allowed, ini_get('open_basedir'));
    }
}
