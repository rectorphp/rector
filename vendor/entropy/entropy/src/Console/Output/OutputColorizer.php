<?php

declare (strict_types=1);
namespace RectorPrefix202612\Entropy\Console\Output;

use RectorPrefix202612\Entropy\Attribute\RelatedTest;
use RectorPrefix202612\Entropy\Console\Enum\Color;
use RectorPrefix202612\Entropy\Tests\Console\Output\OutputColozierTest;
final class OutputColorizer
{
    private bool $useColors;
    public function __construct()
    {
        if (defined('PHPUNIT_COMPOSER_INSTALL')) {
            // enable colors during unit tests
            $this->useColors = \true;
            return;
        }
        $this->useColors = $this->isTty();
    }
    /**
     * @api used in tests
     */
    public function colorize(string $text): string
    {
        $text = $this->normalizeSymfonyTags($text);
        // foreground colors: <fg=green>text</>
        if (preg_match_all('#<fg=(green|yellow|red|cyan|grey)>(.*?)</>#su', $text, $matches, \PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $text = str_replace($match[0], $this->color($match[2], $match[1]), $text);
            }
        }
        // background colors: <bg=green>text</>
        if (preg_match_all('#<bg=(green|yellow|red|cyan)>(.*?)</>#su', $text, $matches, \PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $content = $match[2];
                $color = $match[1];
                $text = str_replace($match[0], $this->background($content, $color), $text);
            }
        }
        // underscore: <options=underscore>text</>
        if (preg_match_all('#<options=underscore>(.*?)</>#su', $text, $matches, \PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $text = str_replace($match[0], $this->underscore($match[1]), $text);
            }
        }
        // bold: <options=bold>text</>
        if (preg_match_all('#<options=bold>(.*?)</>#su', $text, $matches, \PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $text = str_replace($match[0], $this->bold($match[1]), $text);
            }
        }
        return $text;
    }
    /**
     * @api used in tests
     */
    public function underscore(string $text): string
    {
        if (!$this->useColors) {
            return $text;
        }
        return "\x1b[4m" . $text . "\x1b[0m";
    }
    /**
     * @api used in tests
     */
    public function bold(string $text): string
    {
        if (!$this->useColors) {
            return $text;
        }
        return "\x1b[1m" . $text . "\x1b[0m";
    }
    /**
     * @param Color::* $color
     */
    public function color(string $text, string $color): string
    {
        if (!$this->useColors) {
            return $text;
        }
        if ($color === Color::GREEN) {
            return "\x1b[32m" . $text . "\x1b[0m";
        }
        if ($color === Color::YELLOW) {
            return "\x1b[33m" . $text . "\x1b[0m";
        }
        if ($color === Color::RED) {
            return "\x1b[31m" . $text . "\x1b[0m";
        }
        if ($color === Color::CYAN) {
            return "\x1b[36m" . $text . "\x1b[0m";
        }
        if ($color === Color::GREY) {
            // bright black, readable on light and dark backgrounds
            return "\x1b[90m" . $text . "\x1b[0m";
        }
        throw new \RuntimeException('Unhandled color value');
    }
    /**
     * @param Color::* $color
     */
    public function background(string $text, string $color): string
    {
        $text = $this->padding($text);
        if (!$this->useColors) {
            return $text;
        }
        if ($color === Color::GREEN) {
            // background ; foreground
            return "\x1b[42;30m" . $text . "\x1b[0m";
        }
        if ($color === Color::YELLOW || $color === 'orange') {
            return "\x1b[43;30m" . $text . "\x1b[0m";
        }
        if ($color === Color::RED) {
            // WHITE on red (important)
            return "\x1b[41;30m" . $text . "\x1b[0m";
        }
        if ($color === Color::CYAN) {
            return "\x1b[46;30m" . $text . "\x1b[0m";
        }
        throw new \RuntimeException('Unhandled color value');
    }
    /**
     * Translate symfony/console style tags to the tags handled here
     */
    private function normalizeSymfonyTags(string $text): string
    {
        $text = (string) preg_replace('#<info>(.*?)</info>#su', '<fg=green>$1</>', $text);
        $text = (string) preg_replace('#<comment>(.*?)</comment>#su', '<fg=yellow>$1</>', $text);
        $text = (string) preg_replace('#<error>(.*?)</error>#su', '<fg=red>$1</>', $text);
        // explicit closing tags: </fg=green> => </>
        return (string) preg_replace('#</fg=[a-z]+>#', '</>', $text);
    }
    private function padding(string $text): string
    {
        return ' ' . $text . ' ';
    }
    private function isTty(): bool
    {
        if (function_exists('stream_isatty') && defined('STDOUT')) {
            return stream_isatty(\STDOUT);
        }
        // Fallback: respect NO_COLOR if present
        return getenv('NO_COLOR') === \false;
    }
}
