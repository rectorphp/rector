<?php

declare (strict_types=1);
namespace RectorPrefix202612\Entropy\Console\Output;

use RectorPrefix202612\Entropy\Console\Enum\Color;
use RectorPrefix202612\Entropy\Validation\Assert;
/**
 * @api used in many ways
 * @see \Entropy\Tests\Console\Output\OutputPrinterTest
 */
final class OutputPrinter
{
    private bool $isSilent;
    private OutputColorizer $outputColorizer;
    private bool $isRecording = \false;
    private string $recordedOutput = '';
    public function __construct(OutputColorizer $outputColorizer)
    {
        $this->outputColorizer = $outputColorizer;
        // avoid printing to stdout during unit tests
        $this->isSilent = defined('PHPUNIT_COMPOSER_INSTALL');
    }
    /**
     * Turn stdout output off, e.g. for JSON output, or back on, e.g. to debug in unit tests
     */
    public function setSilent(bool $isSilent): void
    {
        $this->isSilent = $isSilent;
    }
    /**
     * Handle color background and foreground tags in the text
     * e.g. <fg=green>text</>, <bg=red>text</>
     */
    public function writeln(string $text, int $newlineCount = 0): void
    {
        $coloredText = $this->outputColorizer->colorize($text);
        $this->write($coloredText . \PHP_EOL);
        if ($newlineCount !== 0) {
            $this->newline($newlineCount);
        }
    }
    public function yellow(string $text): void
    {
        $colorizedText = $this->outputColorizer->color($text, 'yellow');
        $this->writeln($colorizedText);
    }
    public function green(string $text): void
    {
        $colorizedText = $this->outputColorizer->color($text, 'green');
        $this->writeln($colorizedText);
    }
    public function orangeBackground(string $text): void
    {
        $this->writeln($this->outputColorizer->background($text, Color::YELLOW));
    }
    public function greenBackground(string $text): void
    {
        $this->writeln($this->outputColorizer->background($text, Color::GREEN));
    }
    public function redBackground(string $text): void
    {
        $this->writeln($this->outputColorizer->background($text, Color::RED));
    }
    public function newline(int $count = 1): void
    {
        $this->write(str_repeat(\PHP_EOL, $count));
    }
    /**
     * Collect printed output in memory, works even when silent during unit tests
     *
     * @api used in tests
     */
    public function startRecording(): void
    {
        $this->isRecording = \true;
        $this->recordedOutput = '';
    }
    /**
     * Plain text printed since startRecording(), without colors
     *
     * @api used in tests
     */
    public function getRecordedOutput(): string
    {
        return $this->recordedOutput;
    }
    /**
     * @param string[] $items
     */
    public function listing(array $items, string $bulletChar = '*'): void
    {
        Assert::allString($items);
        foreach ($items as $item) {
            $this->writeln(sprintf(' %s %s', $bulletChar, $item));
        }
    }
    public function title(string $text): void
    {
        $this->newline();
        $this->yellow($text);
        $this->yellow(str_repeat('=', strlen($text)));
        $this->newline();
    }
    public function section(string $text): void
    {
        $this->newline();
        $this->yellow($text);
        $this->yellow(str_repeat('-', strlen($text)));
    }
    public function success(string $text): void
    {
        $this->newline();
        $this->writeln($this->outputColorizer->color($this->prefixLines(' [OK] ', $text), Color::GREEN));
    }
    public function warning(string $text): void
    {
        $this->newline();
        $this->writeln($this->outputColorizer->color($this->prefixLines(' [WARNING] ', $text), Color::YELLOW));
    }
    public function error(string $text): void
    {
        $this->newline();
        $this->writeln($this->outputColorizer->color($this->prefixLines(' [ERROR] ', $text), Color::RED));
    }
    /**
     * Ask the user a question and return the trimmed answer, or the default when nothing is entered.
     */
    public function ask(string $question, ?string $default = null): ?string
    {
        $suffix = $default !== null ? sprintf(' [%s]', $default) : '';
        $this->writeln($this->outputColorizer->color($question . $suffix . ':', Color::YELLOW));
        if ($this->isSilent) {
            return $default;
        }
        $answer = fgets(\STDIN);
        if ($answer === \false) {
            return $default;
        }
        $answer = trim($answer);
        return $answer === '' ? $default : $answer;
    }
    private function write(string $text): void
    {
        if ($this->isRecording) {
            $this->recordedOutput .= (string) preg_replace('#\e\[[\d;]*m#', '', $text);
        }
        if ($this->isSilent) {
            return;
        }
        fwrite(\STDOUT, $text);
    }
    /**
     * Indent continuation lines to align under the text after the prefix
     */
    private function prefixLines(string $prefix, string $text): string
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $text));
        $indent = str_repeat(' ', strlen($prefix));
        foreach ($lines as $key => $line) {
            if ($key === 0 || $line === '') {
                continue;
            }
            $lines[$key] = $indent . $line;
        }
        return $prefix . implode("\n", $lines);
    }
}
