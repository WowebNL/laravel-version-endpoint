<?php

declare(strict_types=1);

namespace Woweb\VersionEndpoint\Support;

use Closure;

/**
 * Reads a local file on the request path without letting a failed read turn
 * into an error.
 *
 * Every read the endpoint does is optional: a file that is missing, unreadable
 * or outside the paths open_basedir allows simply has nothing to report. PHP
 * signals those cases with a warning, and Laravel's error handler turns any
 * warning into an exception, so a check like is_readable() on a path outside
 * open_basedir would fail the whole response instead of returning false.
 *
 * There is no way to ask PHP beforehand without hitting the same warning:
 * is_file(), is_readable(), file_exists() and realpath() all raise it, and
 * matching the path against the open_basedir setting by hand would get
 * symlinks wrong, because PHP checks the resolved target (an /etc/os-release
 * that links into /usr/lib is allowed when /usr/lib is). So each read runs
 * under a short-lived error handler instead: a warning or notice during the
 * read means the file has nothing to report, and the previous handler is put
 * back right after.
 */
final class LocalFile
{
    /** The contents of the file, or null when it cannot be read. */
    public static function contents(string $path): ?string
    {
        if ($path === '') {
            return null;
        }

        $contents = self::quietly(
            static fn (): string|false => is_file($path) && is_readable($path) ? file_get_contents($path) : false,
        );

        return is_string($contents) ? $contents : null;
    }

    /** The sha256 hash of the file, or null when it cannot be read. */
    public static function sha256(string $path): ?string
    {
        if ($path === '') {
            return null;
        }

        $hash = self::quietly(
            static fn (): string|false => is_file($path) && is_readable($path) ? hash_file('sha256', $path) : false,
        );

        return is_string($hash) ? $hash : null;
    }

    /**
     * The key and value pairs of an ini-style file such as os-release, or an
     * empty array when the file cannot be read or parsed.
     *
     * @return array<string, mixed>
     */
    public static function iniValues(string $path): array
    {
        $contents = self::contents($path);

        if ($contents === null) {
            return [];
        }

        $values = self::quietly(static fn (): array|false => parse_ini_string($contents));

        return is_array($values) ? $values : [];
    }

    /**
     * The result of the callback, or null when it raised a warning or notice.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T|null
     */
    private static function quietly(Closure $read): mixed
    {
        $failed = false;

        set_error_handler(static function () use (&$failed): bool {
            $failed = true;

            return true;
        }, E_WARNING | E_NOTICE);

        try {
            $result = $read();
        } finally {
            restore_error_handler();
        }

        return $failed ? null : $result;
    }
}
