<?php

declare (strict_types=1);
namespace RectorPrefix202701\Entropy\Reflection;

use RectorPrefix202701\Entropy\Attribute\RelatedTest;
use RectorPrefix202701\Entropy\Tests\Reflection\ClassNameResolver\ClassNameResolverTest;
final class ClassNameResolver
{
    /**
     * Return the single class-like FQN declared in a PHP file, or null when the file
     * declares none or more than one.
     *
     * @return class-string|null
     */
    public static function resolveFromFilePath(string $filePath): ?string
    {
        $fqns = self::resolveNamesFromFilePath($filePath);
        if (count($fqns) === 1) {
            return $fqns[0];
        }
        return null;
    }
    /**
     * Return all class-like FQNs (class, interface, trait, enum) declared in a PHP file,
     * without autoloading or PHP-Parser. Uses token_get_all().
     *
     * @api
     * @return class-string[]
     */
    public static function resolveNamesFromFilePath(string $filePath): array
    {
        if (!is_file($filePath)) {
            return [];
        }
        $code = file_get_contents($filePath);
        if ($code === \false) {
            return [];
        }
        $declarationsCode = self::cutAfterLastDeclaration($code);
        if ($declarationsCode === null) {
            return [];
        }
        $tokens = token_get_all($declarationsCode);
        // check the PHP version, not defined(): PHP_CodeSniffer polyfills missing tokens as strings
        $enumTokenId = \PHP_VERSION_ID >= 80100 ? \T_ENUM : null;
        $nameQualifiedTokenId = \PHP_VERSION_ID >= 80000 ? \T_NAME_QUALIFIED : null;
        $namespace = '';
        $fqns = [];
        // id of the previous token, whitespace and comments excluded
        $previousId = null;
        // a single-char token is a string, its [0] never equals an int token id
        foreach ($tokens as $i => $token) {
            $id = $token[0];
            if (in_array($id, [\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT], \true)) {
                continue;
            }
            if ($id === \T_NAMESPACE) {
                $namespace = self::resolveNamespace($tokens, $i, $nameQualifiedTokenId);
            } elseif (in_array($id, [\T_CLASS, \T_INTERFACE, \T_TRAIT, $enumTokenId], \true) && $previousId !== \T_DOUBLE_COLON) {
                $name = self::resolveName($tokens, $i);
                if ($name !== null) {
                    $fqns[] = $namespace !== '' ? $namespace . '\\' . $name : $name;
                }
            }
            $previousId = $id;
        }
        // De-duplicate while preserving order (in case of weird tokenization)
        /** @var class-string[] $uniqueFqns */
        $uniqueFqns = array_values(array_unique($fqns));
        return $uniqueFqns;
    }
    /**
     * Code up to the "{" after the last word that could declare a class-like, so the class body is never
     * tokenized. The word may also be in a comment or a string, tokens decide that later. Null when there is none.
     */
    private static function cutAfterLastDeclaration(string $code): ?string
    {
        // "$class" and "::class" never declare anything
        $pattern = '/(?<![\w$]|::)(?:class|interface|trait|enum)\b/i';
        if (!preg_match_all($pattern, $code, $matches, \PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $lastMatch = end($matches[0]);
        $bracePosition = strpos($code, '{', $lastMatch[1]);
        return $bracePosition === \false ? $code : (string) substr($code, 0, $bracePosition + 1);
    }
    /**
     * Handle "namespace Foo\Bar;" and "namespace Foo\Bar {"
     *
     * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function resolveNamespace(array $tokens, int $index, ?int $nameQualifiedTokenId): string
    {
        $namespace = '';
        $count = count($tokens);
        for ($i = $index + 1; $i < $count; ++$i) {
            $token = $tokens[$i];
            if ($token === ';' || $token === '{') {
                break;
            }
            // PHP 8+: T_NAME_QUALIFIED can appear; PHP 7: it's T_STRING + T_NS_SEPARATOR
            if (is_array($token) && in_array($token[0], [\T_STRING, \T_NS_SEPARATOR, $nameQualifiedTokenId], \true)) {
                $namespace .= $token[1];
            }
        }
        return trim($namespace, '\\');
    }
    /**
     * The name comes right after the class-like keyword; an anonymous class has none
     *
     * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function resolveName(array $tokens, int $index): ?string
    {
        $count = count($tokens);
        for ($i = $index + 1; $i < $count; ++$i) {
            $token = $tokens[$i];
            if (in_array($token[0], [\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT], \true)) {
                continue;
            }
            return is_array($token) && $token[0] === \T_STRING ? $token[1] : null;
        }
        return null;
    }
}
