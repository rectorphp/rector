<?php

declare (strict_types=1);
namespace Rector\Pest\Tests\ComposerBasedPest3;

use Iterator;
use RectorPrefix202612\PHPUnit\Framework\Attributes\DataProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;
final class ComposerBasedPest3Test extends AbstractRectorTestCase
{
    #[DataProvider('provideData')]
    public function test(string $filePath): void
    {
        $this->doTestFile($filePath);
    }
    public static function provideData(): Iterator
    {
        return self::yieldFilesFromDirectory(__DIR__ . '/Fixture');
    }
    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/config/configured_rule.php';
    }
    protected function provideComposerJsonFilePath(): string
    {
        return __DIR__ . '/config/composer.json';
    }
}
