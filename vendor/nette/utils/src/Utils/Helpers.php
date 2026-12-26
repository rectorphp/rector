<?php

declare (strict_types=1);
/**
 * This file is part of the Nette Framework (https://nette.org)
 * Copyright (c) 2004 David Grudl (https://davidgrudl.com)
 */
namespace RectorPrefix202612\Nette\Utils;

use RectorPrefix202612\Nette;
use function ini_get, strlen;
use const PHP_OS_FAMILY;
/**
 * Miscellaneous utilities.
 */
class Helpers
{
    public const IsWindows = PHP_OS_FAMILY === 'Windows';
    /**
     * Executes a callback and returns the captured output as a string.
     * @param  callable(): void  $func
     * @param-immediately-invoked-callable  $func
     */
    public static function capture(callable $func): string
    {
        ob_start(fn() => '');
        try {
            $func();
            return ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }
    /**
     * Returns the last occurred PHP error or an empty string if no error occurred. Unlike error_get_last(),
     * it is not affected by the PHP directive html_errors and always returns text, not HTML.
     */
    public static function getLastError(): string
    {
        $message = error_get_last()['message'] ?? '';
        $message = ini_get('html_errors') ? Html::htmlToText($message) : $message;
        $message = preg_replace('#^\w+\(.*?\): #', '', $message);
        return $message;
    }
    /**
     * Converts false to null, does not change other values.
     * @param mixed $value
     * @return mixed
     */
    public static function falseToNull($value)
    {
        return $value === \false ? null : $value;
    }
    /**
     * Returns value clamped to the inclusive range of min and max.
     * @return ($value is float ? float : ($min is float ? float : ($max is float ? float : int)))
     * @param float|int $value
     * @param float|int $min
     * @param float|int $max
     */
    public static function clamp($value, $min, $max)
    {
        if ($min > $max) {
            throw new Nette\InvalidArgumentException("Minimum ({$min}) is not less than maximum ({$max}).");
        }
        return min(max($value, $min), $max);
    }
    /**
     * Finds the string from $possibilities most similar to $value using Levenshtein distance, or null if none is close enough.
     * @param  string[]  $possibilities
     */
    public static function getSuggestion(array $possibilities, string $value): ?string
    {
        $best = null;
        $min = (strlen($value) / 4 + 1) * 10 + 0.1;
        foreach (array_unique($possibilities) as $item) {
            if ($item !== $value && ($len = levenshtein($item, $value, 10, 11, 10)) < $min) {
                $min = $len;
                $best = $item;
            }
        }
        return $best;
    }
    /**
     * Compares two values in the same way that PHP does. Recognizes operators: >, >=, <, <=, =, ==, ===, !=, !==, <>
     * @param  '>'|'>='|'<'|'<='|'='|'=='|'==='|'!='|'!=='|'<>'  $operator
     * @param mixed $left
     * @param mixed $right
     */
    public static function compare($left, string $operator, $right): bool
    {
        switch ($operator) {
            case '>':
                return $left > $right;
            case '>=':
                return $left >= $right;
            case '<':
                return $left < $right;
            case '<=':
                return $left <= $right;
            case '=':
            case '==':
                return $left == $right;
            // intentionally ==
            case '===':
                return $left === $right;
            case '!=':
            case '<>':
                return $left != $right;
            // intentionally !=
            case '!==':
                return $left !== $right;
            default:
                throw new Nette\InvalidArgumentException("Unknown operator '{$operator}'");
        }
    }
    /**
     * Splits a class name into namespace and short class name.
     * @return array{string, string}
     */
    public static function splitClassName(string $name): array
    {
        return ($pos = strrpos($name, '\\')) === \false ? ['', $name] : [(string) substr($name, 0, $pos), (string) substr($name, $pos + 1)];
    }
}
