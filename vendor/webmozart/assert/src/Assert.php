<?php

declare (strict_types=1);
/*
 * This file is part of the webmozart/assert package.
 *
 * (c) Bernhard Schussek <bschussek@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace RectorPrefix202612\Webmozart\Assert;

use ArrayAccess;
use Closure;
use Countable;
use DateTime;
use DateTimeImmutable;
use ReflectionFunction;
use ReflectionProperty;
use Throwable;
use Traversable;
/**
 * Efficient assertions to validate the input/output of your methods.
 *
 * @since  1.0
 *
 * @author Bernhard Schussek <bschussek@gmail.com>
 */
class Assert
{
    use Mixin;
    /**
     * @psalm-pure
     *
     * @psalm-assert string $value
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function string($value, $message = ''): string
    {
        if (!\is_string($value)) {
            $message = static::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a string. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert non-empty-string $value
     * @param string|callable():string $message
     *
     * @return non-empty-string
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function stringNotEmpty($value, $message = ''): string
    {
        static::string($value, $message);
        static::notSame($value, '', $message);
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert int $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function integer($value, $message = ''): int
    {
        if (!\is_int($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an integer. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert numeric $value
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @return float|int|string
     * @param mixed $value
     */
    public static function integerish($value, $message = '')
    {
        if (!\is_numeric($value) || $value != (int) $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an integerish value. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert positive-int $value
     *
     * @param string|callable():string $message
     *
     * @return positive-int
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function positiveInteger($value, $message = ''): int
    {
        static::integer($value, $message);
        if ($value < 1) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a positive integer. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     * @psalm-assert non-negative-int $value
     * @param string|callable():string $message
     *
     * @return non-negative-int
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function notNegativeInteger($value, $message = ''): int
    {
        static::integer($value, $message);
        if ($value < 0) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a non negative integer. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     * @psalm-assert negative-int $value
     * @param string|callable():string $message
     *
     * @return negative-int
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function negativeInteger($value, $message = ''): int
    {
        static::integer($value, $message);
        if ($value >= 0) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a negative integer. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert float $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function float($value, $message = ''): float
    {
        if (!\is_float($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a float. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert numeric $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @return float|int|string
     * @param mixed $value
     */
    public static function numeric($value, $message = '')
    {
        if (!\is_numeric($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a numeric. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert positive-int|0 $value
     *
     * @param string|callable():string $message
     *
     * @return positive-int|0
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function natural($value, $message = ''): int
    {
        if (!\is_int($value) || $value < 0) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a non-negative integer. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert bool $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function boolean($value, $message = ''): bool
    {
        if (!\is_bool($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a boolean. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert scalar $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @return bool|float|int|string
     * @param mixed $value
     */
    public static function scalar($value, $message = '')
    {
        if (!\is_scalar($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a scalar. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert object $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function object($value, $message = ''): object
    {
        if (!\is_object($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an object. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert object|class-string $value
     *
     * @param string|callable():string $message
     *
     * @return object|class-string
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function objectish($value, $message = '')
    {
        if (!\is_object($value) && !\is_string($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an objectish value. Got: %s', static::typeToString($value)));
        }
        if (\is_string($value) && !\class_exists($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected class to be defined. Got: %s', $value));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert resource $value
     *
     * @param string|callable():string $message
     *
     * @see https://www.php.net/manual/en/function.get-resource-type.php
     *
     * @return resource
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function resource($value, ?string $type = null, $message = '')
    {
        if (!\is_resource($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a resource. Got: %s', static::typeToString($value), $type));
        }
        if ($type && $type !== \get_resource_type($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a resource of type %2$s. Got: %s', static::typeToString($value), $type));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert object $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function isInitialized($value, string $property, $message = ''): object
    {
        Assert::object($value);
        $reflectionProperty = new ReflectionProperty($value, $property);
        if (\PHP_VERSION_ID < 80100) {
            $reflectionProperty->setAccessible(\true);
        }
        if (!$reflectionProperty->isInitialized($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected property %s to be initialized.', $property));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert callable $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function isCallable($value, $message = ''): callable
    {
        if (!\is_callable($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a callable. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert array $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function isArray($value, $message = ''): array
    {
        if (!\is_array($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an array. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert array|ArrayAccess $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @return mixed[]|\ArrayAccess
     * @param mixed $value
     */
    public static function isArrayAccessible($value, $message = '')
    {
        if (!\is_array($value) && !$value instanceof ArrayAccess) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an array accessible. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert countable $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @return mixed[]|\Countable
     * @param mixed $value
     */
    public static function isCountable($value, $message = '')
    {
        if (!\is_array($value) && !$value instanceof Countable) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a countable. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert iterable $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function isIterable($value, $message = ''): iterable
    {
        if (!\is_array($value) && !$value instanceof Traversable) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an iterable. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @template T of object
     *
     * @psalm-assert T $value
     *
     * @param string|callable():string $message
     * @param mixed $class
     *
     * @return T
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function isInstanceOf($value, $class, $message = ''): object
    {
        static::string($class, 'Expected class as a string. Got: %s');
        if (!$value instanceof $class) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an instance of %2$s. Got: %s', static::typeToString($value), $class));
        }
        return $value;
    }
    /**
     * @template T of object
     *
     * @psalm-assert object $value
     *
     * @param string|callable():string $message
     * @param mixed $class
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function notInstanceOf($value, $class, $message = ''): object
    {
        static::string($class, 'Expected class as a string. Got: %s');
        if (!\is_object($value) || $value instanceof $class) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an instance other than %2$s. Got: %s', static::typeToString($value), $class));
        }
        return $value;
    }
    /**
     * @template T of object
     *
     * @psalm-assert T $value
     *
     * @param mixed $classes
     * @param string|callable():string $message
     *
     * @return T
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function isInstanceOfAny($value, $classes, $message = ''): object
    {
        static::isIterable($classes);
        foreach ($classes as $class) {
            static::string($class, 'Expected class as a string. Got: %s');
            if ($value instanceof $class) {
                return $value;
            }
        }
        $message = self::resolveMessage($message);
        static::reportInvalidArgument(\sprintf($message ?: 'Expected an instance of any of %2$s. Got: %s', static::typeToString($value), \implode(', ', \array_map(\Closure::fromCallable([static::class, 'valueToString']), \iterator_to_array(is_array($classes) ? new \ArrayIterator($classes) : $classes)))));
    }
    /**
     * @template T
     *
     * @psalm-assert object|class-string $value
     *
     * @param mixed $value
     * @param string|callable():string $message
     *
     * @return T
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $classes
     */
    public static function isNotInstanceOfAny($value, $classes, $message = '')
    {
        static::isIterable($classes);
        foreach ($classes as $class) {
            static::string($class, 'Expected class as a string. Got: %s');
            if ($value instanceof $class) {
                $message = self::resolveMessage($message);
                static::reportInvalidArgument(\sprintf($message ?: 'Expected not an instance of %2$s. Got: %s', static::typeToString($value), \implode(', ', \array_map(\Closure::fromCallable([static::class, 'valueToString']), \iterator_to_array(is_array($classes) ? new \ArrayIterator($classes) : $classes)))));
            }
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @template T of object
     *
     * @psalm-assert T|class-string<T> $value
     *
     * @param string|callable():string $message
     * @param mixed $class
     *
     * @return T|class-string<T>
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function isAOf($value, $class, $message = '')
    {
        static::string($class, 'Expected class as a string. Got: %s');
        if (!\is_a($value, $class, \is_string($value))) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an instance of this class or to this class among its parents "%2$s". Got: %s', static::valueToString($value), $class));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @template T
     *
     * @psalm-assert object|class-string $value
     *
     * @param mixed $value
     * @param string|callable():string $message
     *
     * @return object|class-string
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $class
     */
    public static function isNotA($value, $class, $message = '')
    {
        static::objectish($value, $message);
        static::string($class, 'Expected class as a string. Got: %s');
        if (\is_a($value, $class, \is_string($value))) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an instance of this class or to this class among its parents other than "%2$s". Got: %s', static::valueToString($value), $class));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert T $value
     *
     * @template T as object
     *
     * @param mixed $classes
     * @param string|callable():string $message
     *
     * @return T
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function isAnyOf($value, $classes, $message = '')
    {
        static::objectish($value, $message);
        static::isIterable($classes);
        foreach ($classes as $class) {
            static::string($class, 'Expected class as a string. Got: %s');
            if (\is_a($value, $class, \is_string($value))) {
                return $value;
            }
        }
        $message = self::resolveMessage($message);
        static::reportInvalidArgument(\sprintf($message ?: 'Expected an instance of any of this classes or any of those classes among their parents "%2$s". Got: %s', static::valueToString($value), \implode(', ', \iterator_to_array(is_array($classes) ? new \ArrayIterator($classes) : $classes))));
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert empty $value
     *
     * @param string|callable():string $message
     *
     * @return empty
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function isEmpty($value, $message = '')
    {
        if (!empty($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an empty value. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert !empty $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @return mixed
     */
    public static function notEmpty($value, $message = '')
    {
        if (empty($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a non-empty value. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert null $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @return null
     * @param mixed $value
     */
    public static function null($value, $message = '')
    {
        if (null !== $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected null. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert !null $value
     *
     * @param string|callable():string $message
     *
     * @template T
     * @param mixed $value
     * @return T
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function notNull($value, $message = '')
    {
        if (null === $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument($message ?: 'Expected a value other than null.');
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert true $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @return true
     * @param mixed $value
     */
    public static function true($value, $message = ''): bool
    {
        if (\true !== $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to be true. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert false $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @return false
     * @param mixed $value
     */
    public static function false($value, $message = ''): bool
    {
        if (\false !== $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to be false. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert !false $value
     *
     * @param string|callable():string $message
     *
     * @template T
     * @param mixed $value
     * @return T
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function notFalse($value, $message = '')
    {
        if (\false === $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument($message ?: 'Expected a value other than false.');
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     * @param mixed $value
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function ip($value, $message = ''): string
    {
        static::string($value, $message);
        if (\false === \filter_var($value, \FILTER_VALIDATE_IP)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to be an IP. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     * @param mixed $value
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function ipv4($value, $message = ''): string
    {
        static::string($value, $message);
        if (\false === \filter_var($value, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to be an IPv4. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     * @param mixed $value
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function ipv6($value, $message = ''): string
    {
        static::string($value, $message);
        if (\false === \filter_var($value, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to be an IPv6. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     * @param mixed $value
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function email($value, $message = ''): string
    {
        static::string($value, $message);
        if (\false === \filter_var($value, \FILTER_VALIDATE_EMAIL, \FILTER_FLAG_EMAIL_UNICODE)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to be a valid e-mail address. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * Does non-strict comparisons on the items, so ['3', 3] will not pass the assertion.
     * Note: objects with identical properties are also considered equal.
     *
     * @psalm-assert array $values
     *
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($values) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $values
     */
    public static function uniqueValues($values, $message = ''): array
    {
        static::isArray($values);
        $allValues = \count($values);
        $uniqueValues = \count(\array_unique($values));
        if ($allValues !== $uniqueValues) {
            $difference = $allValues - $uniqueValues;
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an array of unique values, but %s of them %s duplicated', $difference, 1 === $difference ? 'is' : 'are'));
        }
        return $values;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $expect
     * @return mixed
     */
    public static function eq($value, $expect, $message = '')
    {
        if ($expect != $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value equal to %2$s. Got: %s', static::valueToString($value), static::valueToString($expect)));
        }
        return $value;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $expect
     * @return mixed
     */
    public static function notEq($value, $expect, $message = '')
    {
        if ($expect == $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a different value than %s.', static::valueToString($expect)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $expect
     * @return mixed
     */
    public static function same($value, $expect, $message = '')
    {
        if ($expect !== $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value identical to %2$s. Got: %s', static::valueToString($value), static::valueToString($expect)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $expect
     * @return mixed
     */
    public static function notSame($value, $expect, $message = '')
    {
        if ($expect === $value) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value not identical to %s.', static::valueToString($expect)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $limit
     * @return mixed
     */
    public static function greaterThan($value, $limit, $message = '')
    {
        if ($value <= $limit) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value greater than %2$s. Got: %s', static::valueToString($value), static::valueToString($limit)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $limit
     * @return mixed
     */
    public static function greaterThanEq($value, $limit, $message = '')
    {
        if ($value < $limit) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value greater than or equal to %2$s. Got: %s', static::valueToString($value), static::valueToString($limit)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $limit
     * @return mixed
     */
    public static function lessThan($value, $limit, $message = '')
    {
        if ($value >= $limit) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value less than %2$s. Got: %s', static::valueToString($value), static::valueToString($limit)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $limit
     * @return mixed
     */
    public static function lessThanEq($value, $limit, $message = '')
    {
        if ($value > $limit) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value less than or equal to %2$s. Got: %s', static::valueToString($value), static::valueToString($limit)));
        }
        return $value;
    }
    /**
     * Inclusive range, so Assert::(3, 3, 5) passes.
     *
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $min
     * @param mixed $max
     * @return mixed
     */
    public static function range($value, $min, $max, $message = '')
    {
        if ($value < $min || $value > $max) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value between %2$s and %3$s. Got: %s', static::valueToString($value), static::valueToString($min), static::valueToString($max)));
        }
        return $value;
    }
    /**
     * A more human-readable alias of Assert::inArray().
     *
     * @psalm-pure
     *
     * @template TAllowed
     * @param mixed $values
     * @param string|callable():string $message
     * @return TAllowed
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function oneOf($value, $values, $message = '')
    {
        static::inArray($value, $values, $message);
        return $value;
    }
    /**
     * Does strict comparison, so Assert::inArray(3, ['3']) does not pass the assertion.
     *
     * @psalm-pure
     *
     * @template TAllowed
     * @param mixed $values
     * @param string|callable():string $message
     * @return TAllowed
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function inArray($value, $values, $message = '')
    {
        static::isArray($values);
        if (!\in_array($value, $values, \true)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected one of: %2$s. Got: %s', static::valueToString($value), \implode(', ', \array_map(\Closure::fromCallable([static::class, 'valueToString']), $values))));
        }
        return $value;
    }
    /**
     * A more human-readable alias of Assert::notInArray().
     *
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $values
     * @return mixed
     */
    public static function notOneOf($value, $values, $message = '')
    {
        static::notInArray($value, $values, $message);
        return $value;
    }
    /**
     * Check that a value is not present
     *
     * Does strict comparison, so Assert::notInArray(3, [1, 2, 3]) will not pass
     * the assertion, but Assert::notInArray(3, ['3']) will.
     *
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $values
     * @return mixed
     */
    public static function notInArray($value, $values, $message = '')
    {
        static::isArray($values);
        if (\in_array($value, $values, \true)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: '%2$s was not expected to contain a value. Got: %s', static::valueToString($value), \implode(', ', \array_map(\Closure::fromCallable([static::class, 'valueToString']), $values))));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $subString
     */
    public static function contains($value, $subString, $message = ''): string
    {
        static::string($value);
        static::string($subString);
        if (strpos($value, $subString) === \false) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain %2$s. Got: %s', static::valueToString($value), static::valueToString($subString)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $subString
     */
    public static function notContains($value, $subString, $message = ''): string
    {
        static::string($value);
        static::string($subString);
        if (strpos($value, $subString) !== \false) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: '%2$s was not expected to be contained in a value. Got: %s', static::valueToString($value), static::valueToString($subString)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function notWhitespaceOnly($value, $message = ''): string
    {
        static::string($value);
        if (\preg_match('/^\s*$/', $value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a non-whitespace string. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $prefix
     */
    public static function startsWith($value, $prefix, $message = ''): string
    {
        static::string($value);
        static::string($prefix);
        if (strncmp($value, $prefix, strlen($prefix)) !== 0) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to start with %2$s. Got: %s', static::valueToString($value), static::valueToString($prefix)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $prefix
     */
    public static function notStartsWith($value, $prefix, $message = ''): string
    {
        static::string($value);
        static::string($prefix);
        if (strncmp($value, $prefix, strlen($prefix)) === 0) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value not to start with %2$s. Got: %s', static::valueToString($value), static::valueToString($prefix)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function startsWithLetter($value, $message = ''): string
    {
        static::string($value);
        $valid = isset($value[0]);
        if ($valid) {
            $locale = \setlocale(\LC_CTYPE, '0');
            \setlocale(\LC_CTYPE, 'C');
            $valid = \ctype_alpha($value[0]);
            \setlocale(\LC_CTYPE, $locale);
        }
        if (!$valid) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to start with a letter. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $suffix
     */
    public static function endsWith($value, $suffix, $message = ''): string
    {
        static::string($value);
        static::string($suffix);
        if (substr_compare($value, $suffix, -strlen($suffix)) !== 0) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to end with %2$s. Got: %s', static::valueToString($value), static::valueToString($suffix)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $suffix
     */
    public static function notEndsWith($value, $suffix, $message = ''): string
    {
        static::string($value);
        static::string($suffix);
        if (substr_compare($value, $suffix, -strlen($suffix)) === 0) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value not to end with %2$s. Got: %s', static::valueToString($value), static::valueToString($suffix)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $pattern
     */
    public static function regex($value, $pattern, $message = ''): string
    {
        static::string($value);
        static::string($pattern);
        if (!\preg_match($pattern, $value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'The value %s does not match the expected pattern.', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $pattern
     */
    public static function notRegex($value, $pattern, $message = ''): string
    {
        static::string($value);
        static::string($pattern);
        if (\preg_match($pattern, $value, $matches, \PREG_OFFSET_CAPTURE)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'The value %s matches the pattern %s (at offset %d).', static::valueToString($value), static::valueToString($pattern), $matches[0][1]));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function unicodeLetters($value, $message = ''): string
    {
        static::string($value, $message);
        if (!\preg_match('/^\p{L}+$/uD', $value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain only Unicode letters. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function alpha($value, $message = ''): string
    {
        static::string($value, $message);
        $locale = \setlocale(\LC_CTYPE, '0');
        \setlocale(\LC_CTYPE, 'C');
        $valid = !\ctype_alpha($value);
        \setlocale(\LC_CTYPE, $locale);
        if ($valid) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain only letters. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function digits($value, $message = ''): string
    {
        static::string($value, $message);
        $locale = \setlocale(\LC_CTYPE, '0');
        \setlocale(\LC_CTYPE, 'C');
        $valid = !\ctype_digit($value);
        \setlocale(\LC_CTYPE, $locale);
        if ($valid) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain digits only. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function alnum($value, $message = ''): string
    {
        static::string($value, $message);
        $locale = \setlocale(\LC_CTYPE, '0');
        \setlocale(\LC_CTYPE, 'C');
        $valid = !\ctype_alnum($value);
        \setlocale(\LC_CTYPE, $locale);
        if ($valid) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain letters and digits only. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert lowercase-string $value
     *
     * @param string|callable():string $message
     *
     * @return lowercase-string
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function lower($value, $message = ''): string
    {
        static::string($value, $message);
        $locale = \setlocale(\LC_CTYPE, '0');
        \setlocale(\LC_CTYPE, 'C');
        $valid = !\ctype_lower($value);
        \setlocale(\LC_CTYPE, $locale);
        if ($valid) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain lowercase characters only. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert string $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function upper($value, $message = ''): string
    {
        static::string($value, $message);
        $locale = \setlocale(\LC_CTYPE, '0');
        \setlocale(\LC_CTYPE, 'C');
        $valid = !\ctype_upper($value);
        \setlocale(\LC_CTYPE, $locale);
        if ($valid) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain uppercase characters only. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $length
     */
    public static function length($value, $length, $message = ''): string
    {
        static::string($value);
        static::integerish($length);
        if ($length !== static::strlen($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain %2$s characters. Got: %s', static::valueToString($value), $length));
        }
        return $value;
    }
    /**
     * Inclusive min.
     *
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $min
     */
    public static function minLength($value, $min, $message = ''): string
    {
        static::string($value);
        static::integerish($min);
        if (static::strlen($value) < $min) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain at least %2$s characters. Got: %s', static::valueToString($value), $min));
        }
        return $value;
    }
    /**
     * Inclusive max.
     *
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $max
     */
    public static function maxLength($value, $max, $message = ''): string
    {
        static::string($value);
        static::integerish($max);
        if (static::strlen($value) > $max) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain at most %2$s characters. Got: %s', static::valueToString($value), $max));
        }
        return $value;
    }
    /**
     * Inclusive, so Assert::lengthBetween('asd', 3, 5); passes the assertion.
     *
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     * @param mixed $min
     * @param mixed $max
     */
    public static function lengthBetween($value, $min, $max, $message = ''): string
    {
        static::string($value);
        static::integerish($min);
        static::integerish($max);
        $length = static::strlen($value);
        if ($length < $min || $length > $max) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a value to contain between %2$s and %3$s characters. Got: %s', static::valueToString($value), $min, $max));
        }
        return $value;
    }
    /**
     * Will also pass if $value is a directory, use Assert::file() instead if you need to be sure it is a file.
     *
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function fileExists($value, $message = ''): string
    {
        static::string($value);
        if (!\file_exists($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'The path %s does not exist.', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function file($value, $message = ''): string
    {
        static::string($value);
        if (!\is_file($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'The path %s is not a file.', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function directory($value, $message = ''): string
    {
        static::string($value);
        if (!\is_dir($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'The path %s is not a directory.', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function readable($value, $message = ''): string
    {
        static::string($value);
        if (!\is_readable($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'The path %s is not readable.', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function writable($value, $message = ''): string
    {
        static::string($value);
        if (!\is_writable($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'The path %s is not writable.', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-assert class-string $value
     *
     * @param string|callable():string $message
     *
     * @return class-string
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function classExists($value, $message = ''): string
    {
        static::string($value);
        if (!\class_exists($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an existing class name. Got: %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @template ExpectedType of object
     *
     * @psalm-assert class-string<ExpectedType> $value
     *
     * @param mixed $class
     * @param string|callable():string $message
     *
     * @return class-string<ExpectedType>
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function subclassOf($value, $class, $message = ''): string
    {
        static::string($value);
        static::string($class);
        if (!\is_subclass_of($value, $class)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected a sub-class of %2$s. Got: %s', static::valueToString($value), static::valueToString($class)));
        }
        return $value;
    }
    /**
     * @psalm-assert class-string $value
     *
     * @param string|callable():string $message
     *
     * @return class-string
     *
     * @psalm-taint-specialize
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function interfaceExists($value, $message = ''): string
    {
        static::string($value);
        if (!\interface_exists($value)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an existing interface name. got %s', static::valueToString($value)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @template ExpectedType of object
     *
     * @psalm-assert class-string<ExpectedType>|ExpectedType $value
     *
     * @param mixed $interface
     * @param string|callable():string $message
     *
     * @return class-string<ExpectedType>|ExpectedType
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function implementsInterface($value, $interface, $message = '')
    {
        static::objectish($value);
        $implements = \class_implements($value);
        static::isArray($implements);
        if (!\in_array($interface, $implements, \true)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an implementation of %2$s. Got: %s', static::valueToString($value), static::valueToString($interface)));
        }
        return $value;
    }
    /**
     * @psalm-pure
     *
     * @template T as class-string|object
     * @param mixed $classOrObject
     * @param string|callable():string $message
     *
     * @return T
     * @psalm-flow ($classOrObject) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $property
     */
    public static function propertyExists($classOrObject, $property, $message = '')
    {
        static::objectish($classOrObject);
        if (!\property_exists($classOrObject, $property)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected the property %s to exist.', static::valueToString($property)));
        }
        return $classOrObject;
    }
    /**
     * @psalm-pure
     *
     * @template T as class-string|object
     * @param mixed $classOrObject
     * @param string|callable():string $message
     *
     * @return T
     * @psalm-flow ($classOrObject) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $property
     */
    public static function propertyNotExists($classOrObject, $property, $message = '')
    {
        if (!(\is_string($classOrObject) || \is_object($classOrObject)) || \property_exists($classOrObject, $property)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected the property %s to not exist.', static::valueToString($property)));
        }
        return $classOrObject;
    }
    /**
     * @psalm-pure
     *
     * @template T as class-string|object
     * @param mixed $classOrObject
     * @param string|callable():string $message
     *
     * @return T
     * @psalm-flow ($classOrObject) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $method
     */
    public static function methodExists($classOrObject, $method, $message = '')
    {
        static::objectish($classOrObject);
        if (!\method_exists($classOrObject, $method)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected the method %s to exist.', static::valueToString($method)));
        }
        return $classOrObject;
    }
    /**
     * @psalm-pure
     *
     * @template T as class-string|object
     * @param mixed $classOrObject
     * @param string|callable():string $message
     *
     * @return T
     * @psalm-flow ($classOrObject) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $method
     */
    public static function methodNotExists($classOrObject, $method, $message = '')
    {
        static::objectish($classOrObject);
        if (\method_exists($classOrObject, $method)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected the method %s to not exist.', static::valueToString($method)));
        }
        return $classOrObject;
    }
    /**
     * @psalm-pure
     *
     * @param string|int $key
     * @param string|callable():string $message
     *
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $array
     */
    public static function keyExists($array, $key, $message = ''): array
    {
        static::isArray($array, $message);
        if (!(isset($array[$key]) || \array_key_exists($key, $array))) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected the key %s to exist.', static::valueToString($key)));
        }
        return $array;
    }
    /**
     * @psalm-pure
     *
     * @param mixed $keys
     * @param string|callable():string $message
     *
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $array
     */
    public static function keysExist($array, $keys, $message = ''): array
    {
        static::isArray($array, $message);
        static::isIterable($keys);
        $missing = [];
        foreach ($keys as $key) {
            static::validArrayKey($key, 'Expected an array key. Got: %s');
            if (!(isset($array[$key]) || \array_key_exists($key, $array))) {
                $missing[] = $key;
            }
        }
        if ([] !== $missing) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected the keys %s to exist.', \implode(', ', \array_map(\Closure::fromCallable([static::class, 'valueToString']), $missing))));
        }
        return $array;
    }
    /**
     * @psalm-pure
     *
     * @param string|int $key
     * @param string|callable():string $message
     *
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $array
     */
    public static function keyNotExists($array, $key, $message = ''): array
    {
        static::isArray($array, $message);
        if (isset($array[$key]) || \array_key_exists($key, $array)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected the key %s to not exist.', static::valueToString($key)));
        }
        return $array;
    }
    /**
     * Checks if a value is a valid array key (int or string).
     *
     * @psalm-pure
     *
     * @psalm-assert array-key $value
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @return int|string
     * @param mixed $value
     */
    public static function validArrayKey($value, $message = '')
    {
        if (!(\is_int($value) || \is_string($value))) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected string or integer. Got: %s', static::typeToString($value)));
        }
        return $value;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     * @return mixed[]|\Countable
     * @param mixed $array
     * @param mixed $number
     */
    public static function count($array, $number, $message = '')
    {
        static::isCountable($array);
        static::integerish($number);
        static::eq(\count($array), $number, fn() => static::resolveMessage($message) ?: \sprintf($message ?: 'Expected an array to contain %d elements. Got: %d.', $number, \count($array)));
        return $array;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     * @return mixed[]|\Countable
     * @param mixed $array
     * @param mixed $min
     */
    public static function minCount($array, $min, $message = '')
    {
        static::isCountable($array);
        static::integerish($min);
        if (\count($array) < $min) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an array to contain at least %2$d elements. Got: %d', \count($array), $min));
        }
        return $array;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     * @return mixed[]|\Countable
     * @param mixed $array
     * @param mixed $max
     */
    public static function maxCount($array, $max, $message = '')
    {
        static::isCountable($array);
        static::integerish($max);
        if (\count($array) > $max) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an array to contain at most %2$d elements. Got: %d', \count($array), $max));
        }
        return $array;
    }
    /**
     * @param string|callable():string $message
     *
     * @psalm-taint-specialize
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     * @return mixed[]|\Countable
     * @param mixed $array
     * @param mixed $min
     * @param mixed $max
     */
    public static function countBetween($array, $min, $max, $message = '')
    {
        static::isCountable($array);
        static::integerish($min);
        static::integerish($max);
        $count = \count($array);
        if ($count < $min || $count > $max) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument(\sprintf($message ?: 'Expected an array to contain between %2$d and %3$d elements. Got: %d', $count, $min, $max));
        }
        return $array;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert list<mixed> $array
     *
     * @param string|callable():string $message
     *
     * @return list<mixed>
     *
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $array
     */
    public static function isList($array, $message = ''): array
    {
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
        if (!\is_array($array) || !$arrayIsListFunction($array)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument($message ?: 'Expected list - non-associative array.');
        }
        return $array;
    }
    /**
     * @psalm-pure
     *
     * @psalm-assert non-empty-list<mixed> $array
     *
     * @param string|callable():string $message
     *
     * @return non-empty-list<mixed>
     *
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $array
     */
    public static function isNonEmptyList($array, $message = ''): array
    {
        static::isList($array, $message);
        static::notEmpty($array, $message);
        return $array;
    }
    /**
     * @psalm-pure
     *
     * @template T of object
     *
     * @psalm-assert list<T> $array
     *
     * @param mixed $class
     * @param string|callable():string $message
     *
     * @return list<T>
     *
     * @throws InvalidArgumentException
     * @param mixed $array
     */
    public static function isListOf($array, $class, $message = ''): array
    {
        static::isList($array, $message);
        foreach ($array as $entry) {
            static::isInstanceOf($entry, $class, $message);
        }
        return $array;
    }
    /**
     * @psalm-pure
     *
     * @template T of object
     *
     * @psalm-assert non-empty-list<T> $array
     *
     * @param mixed $class
     * @param string|callable():string $message
     *
     * @return non-empty-list<T>
     *
     * @throws InvalidArgumentException
     * @param mixed $array
     */
    public static function isNonEmptyListOf($array, $class, $message = ''): array
    {
        static::isListOf($array, $class, $message);
        static::notEmpty($array, $message);
        return $array;
    }
    /**
     * @psalm-pure
     *
     * @template T
     *
     * @psalm-assert array<string, T> $array
     *
     * @param mixed $array
     * @param string|callable():string $message
     *
     * @return array<string, T>
     *
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function isMap($array, $message = ''): array
    {
        static::isArray($array, $message);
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
        if (\count($array) > 0 && $arrayIsListFunction($array)) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument($message ?: 'Expected map - associative array with string keys.');
        }
        return $array;
    }
    /**
     * @param mixed $callable
     * @param string|callable():string $message
     *
     * @return Closure|callable-string
     *
     * @psalm-taint-specialize
     * @psalm-flow ($callable) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function isStatic($callable, $message = '')
    {
        static::isCallable($callable, $message);
        $callable = static::callableToClosure($callable);
        $reflection = new ReflectionFunction($callable);
        if (!$reflection->isStatic()) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument($message ?: 'Closure is not static.');
        }
        return $callable;
    }
    /**
     * @param mixed $callable
     * @param string|callable():string $message
     *
     * @return Closure|callable-string
     *
     * @psalm-taint-specialize
     * @psalm-flow ($callable) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function notStatic($callable, $message = '')
    {
        static::isCallable($callable, $message);
        $callable = static::callableToClosure($callable);
        $reflection = new ReflectionFunction($callable);
        if ($reflection->isStatic()) {
            $message = self::resolveMessage($message);
            static::reportInvalidArgument($message ?: 'Closure is not static.');
        }
        return $callable;
    }
    /**
     * @psalm-pure
     *
     * @template T
     *
     * @psalm-assert array<string, T> $array
     * @psalm-assert !empty $array
     *
     * @param mixed $array
     * @param string|callable():string $message
     *
     * @return non-empty-array<string, T>
     *
     * @psalm-flow ($array) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function isNonEmptyMap($array, $message = ''): array
    {
        static::isMap($array, $message);
        static::notEmpty($array, $message);
        return $array;
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     *
     * @psalm-flow ($value) -> return
     *
     * @throws InvalidArgumentException
     * @param mixed $value
     */
    public static function uuid($value, $message = ''): string
    {
        static::string($value, $message);
        $uuid = '[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12}';
        // URN form as specified by RFC 9562, e.g. "urn:uuid:ff6f8cb0-...".
        if (strncmp($value, 'urn:uuid:', strlen('urn:uuid:')) === 0 && \preg_match('/^urn:uuid:' . $uuid . '$/D', $value)) {
            return $value;
        }
        // "uuid:" prefix, optionally combined with the curly-braced form.
        if (strncmp($value, 'uuid:', strlen('uuid:')) === 0 && \preg_match('/^uuid:(?:' . $uuid . '|\{' . $uuid . '\})$/D', $value)) {
            return $value;
        }
        // Curly-braced form; the braces must be a matching pair.
        if (strncmp($value, '{', strlen('{')) === 0 && substr_compare($value, '}', -strlen('}')) === 0 && \preg_match('/^\{' . $uuid . '\}$/D', $value)) {
            return $value;
        }
        // Plain form, including the nil UUID with all 128 bits set to zero.
        if (\preg_match('/^' . $uuid . '$/D', $value)) {
            return $value;
        }
        $message = self::resolveMessage($message);
        static::reportInvalidArgument(\sprintf($message ?: 'Value %s is not a valid UUID.', static::valueToString($value)));
    }
    /**
     * @template T as callable
     *
     * @param mixed $expression
     * @param string|callable():string $message
     * @param class-string<Throwable> $class
     *
     * @return T
     *
     * @psalm-taint-specialize
     * @psalm-flow ($expression) -> return
     *
     * @throws InvalidArgumentException
     */
    public static function throws($expression, string $class = Throwable::class, $message = ''): callable
    {
        static::string($class);
        static::isCallable($expression);
        $actual = 'none';
        try {
            $expression();
        } catch (Throwable $e) {
            $actual = \get_class($e);
            if ($e instanceof $class) {
                return $expression;
            }
        }
        $message = self::resolveMessage($message);
        static::reportInvalidArgument($message ?: \sprintf('Expected to throw "%s", got "%s"', $class, $actual));
    }
    /**
     * @psalm-pure
     *
     * @return Closure|callable-string
     */
    protected static function callableToClosure(callable $callable)
    {
        if (\is_string($callable) && \function_exists($callable)) {
            return $callable;
        }
        if ($callable instanceof Closure) {
            return $callable;
        }
        return \Closure::fromCallable($callable);
    }
    /**
     * @psalm-pure
     * @param mixed $value
     */
    protected static function valueToString($value): string
    {
        if (null === $value) {
            return 'null';
        }
        if (\true === $value) {
            return 'true';
        }
        if (\false === $value) {
            return 'false';
        }
        if (\is_array($value)) {
            return 'array';
        }
        if (\is_object($value)) {
            if (\method_exists($value, '__toString')) {
                return \get_class($value) . ': ' . self::valueToString($value->__toString());
            }
            if ($value instanceof DateTime || $value instanceof DateTimeImmutable) {
                return \get_class($value) . ': ' . self::valueToString($value->format('c'));
            }
            if (class_exists(\get_class($value))) {
                return \get_class($value) . '::' . $value->name;
            }
            return \get_class($value);
        }
        if (\is_resource($value)) {
            return 'resource';
        }
        if (\is_string($value)) {
            return '"' . $value . '"';
        }
        return (string) $value;
    }
    /**
     * @psalm-pure
     * @param mixed $value
     */
    protected static function typeToString($value): string
    {
        return \is_object($value) ? \get_class($value) : \gettype($value);
    }
    protected static function strlen(string $value): int
    {
        if (!\function_exists('mb_detect_encoding') && !\function_exists('RectorPrefix202612\mb_detect_encoding')) {
            return \strlen($value);
        }
        if (\false === $encoding = \mb_detect_encoding($value)) {
            return \strlen($value);
        }
        return \mb_strlen($value, $encoding);
    }
    /**
     * @psalm-pure this method is not supposed to perform side effects
     *
     * @throws InvalidArgumentException
     * @return never
     */
    protected static function reportInvalidArgument(string $message)
    {
        throw new InvalidArgumentException($message);
    }
    /**
     * @psalm-pure
     *
     * @param string|callable():string $message
     */
    protected static function resolveMessage($message): string
    {
        return \is_callable($message) ? $message() : $message;
    }
    private function __construct()
    {
    }
}
