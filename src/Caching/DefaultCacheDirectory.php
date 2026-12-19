<?php

declare (strict_types=1);
namespace Rector\Caching;

use Rector\Exception\Cache\CachingException;
/**
 * Per-user directory in the system temp, that no other local user can write to
 *
 * @see \Rector\Tests\Caching\DefaultCacheDirectoryTest
 */
final class DefaultCacheDirectory
{
    public static function getPath(): string
    {
        return sys_get_temp_dir() . '/rector_' . self::resolveCurrentUserId();
    }
    /**
     * Custom cache directories are the responsibility of the user, e.g. they can be shared on purpose
     */
    public static function ensureIsPrivate(string $cacheDirectory): void
    {
        $defaultCacheDirectory = self::getPath();
        if (strncmp($cacheDirectory . '/', $defaultCacheDirectory . '/', strlen($defaultCacheDirectory . '/')) !== 0) {
            return;
        }
        self::createPrivateDirectory($defaultCacheDirectory);
    }
    public static function createPrivateDirectory(string $directory): void
    {
        // the directory might exist already, even created by a parallel process; it is verified below either way
        if (!is_dir($directory)) {
            @mkdir($directory, 0700);
        }
        clearstatcache(\true, $directory);
        if (!is_link($directory) && is_dir($directory) && self::isWritableOnlyByCurrentUser($directory)) {
            return;
        }
        throw new CachingException(sprintf('Cache directory "%s" cannot be used, as it must be a real directory owned and writable only by the current user. Remove it, or set your own directories via "->withCache(cacheDirectory: ..., containerCacheDirectory: ...)"', $directory));
    }
    private static function isWritableOnlyByCurrentUser(string $directory): bool
    {
        // Windows has no POSIX owner and permissions, and its temp directory is per-user already
        if (\DIRECTORY_SEPARATOR === '\\') {
            return \true;
        }
        return fileowner($directory) === self::resolveCurrentUserId() && (fileperms($directory) & 022) === 0;
    }
    private static function resolveCurrentUserId(): int
    {
        // the posix extension is optional, while a new file always belongs to the current user
        $temporaryFile = tmpfile();
        if ($temporaryFile === \false) {
            throw new CachingException(sprintf('Temp directory "%s" is not writable', sys_get_temp_dir()));
        }
        $fileStats = fstat($temporaryFile);
        fclose($temporaryFile);
        if ($fileStats === \false) {
            throw new CachingException('Current user id could not be resolved');
        }
        return $fileStats['uid'];
    }
}
