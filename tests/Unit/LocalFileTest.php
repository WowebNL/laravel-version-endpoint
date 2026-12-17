<?php

declare(strict_types=1);

namespace Woweb\VersionEndpoint\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Woweb\VersionEndpoint\Support\LocalFile;

class LocalFileTest extends TestCase
{
    private string $path = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir().'/version-endpoint-local-file-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }

        parent::tearDown();
    }

    #[Test]
    public function it_reads_the_contents_and_hash_of_a_readable_file(): void
    {
        file_put_contents($this->path, "ID=debian\nVERSION_ID=\"13\"\n");

        $this->assertSame("ID=debian\nVERSION_ID=\"13\"\n", LocalFile::contents($this->path));
        $this->assertSame(hash_file('sha256', $this->path), LocalFile::sha256($this->path));
        $this->assertSame(['ID' => 'debian', 'VERSION_ID' => '13'], LocalFile::iniValues($this->path));
    }

    #[Test]
    public function it_returns_nothing_for_a_missing_file_or_an_empty_path(): void
    {
        $this->assertNull(LocalFile::contents($this->path));
        $this->assertNull(LocalFile::sha256($this->path));
        $this->assertSame([], LocalFile::iniValues($this->path));

        $this->assertNull(LocalFile::contents(''));
        $this->assertNull(LocalFile::sha256(''));
        $this->assertSame([], LocalFile::iniValues(''));
    }

    #[Test]
    public function it_returns_nothing_for_a_directory(): void
    {
        $this->assertNull(LocalFile::contents(sys_get_temp_dir()));
        $this->assertNull(LocalFile::sha256(sys_get_temp_dir()));
    }

    #[Test]
    public function it_returns_no_values_for_a_file_that_does_not_parse(): void
    {
        file_put_contents($this->path, "ID=debian\nBROKEN=\"unterminated\n");

        $this->assertSame([], LocalFile::iniValues($this->path));
    }

    #[Test]
    public function it_keeps_warnings_away_from_the_error_handler_and_restores_it_afterwards(): void
    {
        file_put_contents($this->path, "ID=debian\nBROKEN=\"unterminated\n");

        $raised = [];
        set_error_handler(static function (int $level, string $message) use (&$raised): bool {
            $raised[] = $message;

            return true;
        });

        try {
            LocalFile::iniValues($this->path);
            $this->assertSame([], $raised);

            trigger_error('after the read', E_USER_WARNING);
            $this->assertSame(['after the read'], $raised);
        } finally {
            restore_error_handler();
        }
    }
}
