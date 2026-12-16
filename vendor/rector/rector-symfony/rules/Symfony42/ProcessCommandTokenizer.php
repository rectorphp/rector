<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony42;

/**
 * Splits a command line to its arguments, e.g. "ls -l" to ["ls", "-l"]
 *
 * @see \Rector\Symfony\Tests\Symfony42\ProcessCommandTokenizerTest
 */
final class ProcessCommandTokenizer
{
    /**
     * @var string
     */
    private const TOKEN_REGEX = '#(?<space>\s+)|"(?<double>(?:[^"\\\\]|\\\\.)*)"|\'(?<single>(?:[^\'\\\\]|\\\\.)*)\'|\\\\(?<escaped>.?)|(?<char>.)#s';
    /**
     * @return string[]
     */
    public function tokenize(string $command): array
    {
        preg_match_all(self::TOKEN_REGEX, $command, $matches, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
        $tokens = [];
        $token = null;
        foreach ($matches as $match) {
            if ($match['space'] !== null) {
                if ($token !== null) {
                    $tokens[] = $token;
                    $token = null;
                }
                continue;
            }
            $quoted = $match['double'] ?? $match['single'];
            $token .= $quoted !== null ? stripcslashes($quoted) : $match['escaped'] ?? $match['char'];
        }
        if ($token !== null) {
            $tokens[] = $token;
        }
        return $tokens;
    }
}
