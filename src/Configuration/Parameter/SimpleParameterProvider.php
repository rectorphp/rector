<?php

declare (strict_types=1);
namespace Rector\Configuration\Parameter;

use Rector\Configuration\Option;
use Rector\Exception\ShouldNotHappenException;
use Rector\Skipper\FileSystem\PathNormalizer;
use SplObjectStorage;
use RectorPrefix202612\Webmozart\Assert\Assert;
final class SimpleParameterProvider
{
    /**
     * Parameters that never change the refactored output - runtime tuning and reporting only.
     * They are excluded from the cache invalidation hash, so toggling e.g. parallel or memory
     * limit does not drop the whole cache.
     *
     * @var array<Option::*>
     */
    private const CACHE_IGNORED_PARAMETER_NAMES = [Option::SOURCE, Option::PARALLEL, Option::PARALLEL_JOB_SIZE, Option::PARALLEL_MAX_NUMBER_OF_PROCESSES, Option::PARALLEL_JOB_TIMEOUT_IN_SECONDS, Option::MEMORY_LIMIT, Option::NO_DIFFS, Option::CACHE_DIR, Option::CONTAINER_CACHE_DIRECTORY, Option::EDITOR_URL, Option::ABSOLUTE_FILE_PATH, Option::REPORT_UNUSED_SKIPS, Option::IS_RECTORCONFIG_BUILDER_RECREATED, Option::IS_RUN_NARROWED, Option::IS_CACHED_RUN, Option::SKIPPED_RECTOR_RULES, Option::SKIPPED_NON_RECTOR_CLASSES, Option::SKIPPED_START_WITH_SHORT_OPEN_TAG_FILES, Option::DEPRECATED_ATTRIBUTES_SETS_ARGS, Option::DEPRECATED_COMPOSER_BASED_ARGS, Option::DEPRECATED_PREPARED_SETS_ARGS, Option::LEVEL_OVERFLOWS, Option::COMPOSER_BOUND_RULE_CONFIGURATIONS, Option::ROOT_STANDALONE_REGISTERED_RULES, Option::SET_REGISTERED_RULES];
    /**
     * Parameters compared by direction instead of the strict hash: adding a rule/set or removing a
     * skip means more work and must drop the cache, while removing a rule/set or adding a skip is
     * safe and keeps it. Handled in ChangedFilesDetector, so they are excluded from the strict hash.
     *
     * @var array<Option::*>
     */
    private const CACHE_DIRECTIONAL_PARAMETER_NAMES = [Option::REGISTERED_RECTOR_RULES, Option::REGISTERED_RECTOR_SETS, Option::SKIP];
    /**
     * Absolute-path options anchored to the project before hashing, so a checkout at a different
     * path is not read as a changed configuration.
     * @var array<Option::*>
     */
    private const CACHE_PROJECT_PATH_PARAMETER_NAMES = [Option::PATHS, Option::AUTOLOAD_PATHS, Option::BOOTSTRAP_FILES, Option::SKIP_IMPORT_PATHS];
    /**
     * @var array<string, mixed>
     */
    private static array $parameters = [];
    /**
     * @param Option::* $name
     * @param mixed $value
     */
    public static function addParameter(string $name, $value): void
    {
        if (is_array($value)) {
            $mergedParameters = array_merge(self::$parameters[$name] ?? [], $value);
            self::$parameters[$name] = $mergedParameters;
        } else {
            self::$parameters[$name][] = $value;
        }
    }
    /**
     * @param Option::* $name
     * @param mixed $value
     */
    public static function setParameter(string $name, $value): void
    {
        self::$parameters[$name] = $value;
    }
    /**
     * @param Option::* $name
     * @return mixed[]
     */
    public static function provideArrayParameter(string $name): array
    {
        $parameter = self::$parameters[$name] ?? [];
        Assert::isArray($parameter);
        $arrayIsListFunction = function (array $array): bool {
            if (function_exists('array_is_list')) {
                return array_is_list($array);
            }
            if ($array === []) {
                return \true;
            }
            $current_key = 0;
            foreach ($array as $key => $noop) {
                if ($key !== $current_key) {
                    return \false;
                }
                ++$current_key;
            }
            return \true;
        };
        if ($arrayIsListFunction($parameter)) {
            // remove duplicates
            $uniqueParameters = array_unique($parameter, \SORT_REGULAR);
            return array_values($uniqueParameters);
        }
        return $parameter;
    }
    /**
     * @param Option::* $name
     */
    public static function hasParameter(string $name): bool
    {
        return array_key_exists($name, self::$parameters);
    }
    /**
     * @param Option::* $name
     */
    public static function provideStringParameter(string $name, ?string $default = null): string
    {
        if ($default === null) {
            self::ensureParameterIsSet($name);
        }
        return self::$parameters[$name] ?? $default;
    }
    public static function provideIntParameter(string $key): int
    {
        return self::$parameters[$key];
    }
    /**
     * @param Option::* $name
     */
    public static function provideBoolParameter(string $name, ?bool $default = null): bool
    {
        if ($default === null) {
            self::ensureParameterIsSet($name);
        }
        return self::$parameters[$name] ?? $default;
    }
    /**
     * Strict hash for cache invalidation. Ignored and directionally compared parameters are left
     * out, so only a real change to an output-affecting parameter drops the cache.
     */
    public static function hashForCacheInvalidation(): string
    {
        $strictParameters = self::$parameters;
        foreach (array_merge(self::CACHE_IGNORED_PARAMETER_NAMES, self::CACHE_DIRECTIONAL_PARAMETER_NAMES) as $ignoredName) {
            unset($strictParameters[$ignoredName]);
        }
        $projectPathPrefix = self::projectPathPrefix();
        foreach (self::CACHE_PROJECT_PATH_PARAMETER_NAMES as $pathParameterName) {
            if (!isset($strictParameters[$pathParameterName]) || !is_array($strictParameters[$pathParameterName])) {
                continue;
            }
            $strictParameters[$pathParameterName] = self::relativizeProjectPaths($strictParameters[$pathParameterName], $projectPathPrefix);
        }
        ksort($strictParameters);
        return sha1(serialize(self::canonicalizeObjects($strictParameters, new SplObjectStorage())));
    }
    /**
     * @return array{rules: mixed[], sets: mixed[], skip: mixed[]}
     */
    public static function provideCacheDirectionalParameters(): array
    {
        $projectPathPrefix = self::projectPathPrefix();
        return ['rules' => self::relativizeProjectPaths((array) (self::$parameters[Option::REGISTERED_RECTOR_RULES] ?? []), $projectPathPrefix), 'sets' => self::relativizeProjectPaths((array) (self::$parameters[Option::REGISTERED_RECTOR_SETS] ?? []), $projectPathPrefix), 'skip' => self::relativizeProjectPaths((array) (self::$parameters[Option::SKIP] ?? []), $projectPathPrefix)];
    }
    /**
     * Strips the project prefix off absolute config paths, so the same configuration hashes alike
     * across checkouts instead of tying the cache to one directory.
     *
     * @param mixed[] $parameters
     * @return mixed[]
     */
    private static function relativizeProjectPaths(array $parameters, string $projectPathPrefix): array
    {
        foreach ($parameters as $key => $value) {
            if (is_array($value)) {
                $parameters[$key] = self::relativizeProjectPaths($value, $projectPathPrefix);
                continue;
            }
            if (!is_string($value)) {
                continue;
            }
            // compared with normalized separators: on Windows getcwd() reports backslashes,
            // while a config path built with "/" keeps them, although both name the same directory
            $normalizedValue = PathNormalizer::normalize($value);
            if (strncmp($normalizedValue, $projectPathPrefix, strlen($projectPathPrefix)) === 0) {
                $parameters[$key] = (string) substr($normalizedValue, strlen($projectPathPrefix));
            }
        }
        return $parameters;
    }
    /**
     * serialize() writes object properties in declaration order, which differs for the same class
     * between runtimes: PHPStan Turbo replaces e.g. PHPStan\Type\MixedType with a native class
     * declaring its properties in another order. The main process and the Turbo workers would then
     * hash the same configuration differently and keep clearing each other's cache.
     *
     * Each object is expanded only once, then referred to by its position. Rule configuration can hold PHPStan types
     * with a large graph of shared objects, expanding them on every path would never finish.
     *
     * @param SplObjectStorage<object, int> $visitedObjects
     * @param mixed $value
     * @return mixed
     */
    private static function canonicalizeObjects($value, SplObjectStorage $visitedObjects)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::canonicalizeObjects($item, $visitedObjects);
            }
            return $value;
        }
        if (!is_object($value)) {
            return $value;
        }
        if ($visitedObjects->offsetExists($value)) {
            return get_class($value) . '#' . $visitedObjects[$value];
        }
        $visitedObjects[$value] = $visitedObjects->count();
        $properties = (array) $value;
        ksort($properties);
        return [get_class($value) => self::canonicalizeObjects($properties, $visitedObjects)];
    }
    /**
     * Normalized to "/" separators, so the prefix compares alike with config paths on every platform.
     * Empty when the working directory cannot be resolved, which makes the relativizing above a
     * no-op rather than a wrong answer.
     */
    private static function projectPathPrefix(): string
    {
        $currentDirectory = getcwd();
        if ($currentDirectory === \false) {
            return '';
        }
        return rtrim(PathNormalizer::normalize($currentDirectory), '/') . '/';
    }
    /**
     * @param Option::* $name
     */
    private static function ensureParameterIsSet(string $name): void
    {
        if (array_key_exists($name, self::$parameters)) {
            return;
        }
        throw new ShouldNotHappenException(sprintf('Parameter "%s" was not found', $name));
    }
}
