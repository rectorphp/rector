<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\StaticCall;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name\FullyQualified;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#assetmapper
 * @see \Rector\Symfony\Tests\Symfony80\Rector\StaticCall\ImportMapConfigReaderSplitToImportMapEntryRector\ImportMapConfigReaderSplitToImportMapEntryRectorTest
 */
final class ImportMapConfigReaderSplitToImportMapEntryRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/asset-mapper', '>=7.1');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated ImportMapConfigReader::splitPackageNameAndFilePath() with ImportMapEntry::splitPackageNameAndFilePath()', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\AssetMapper\ImportMap\ImportMapConfigReader;

[$packageName, $filePath] = ImportMapConfigReader::splitPackageNameAndFilePath('foo/bar.js');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
[$packageName, $filePath] = \Symfony\Component\AssetMapper\ImportMap\ImportMapEntry::splitPackageNameAndFilePath('foo/bar.js');
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [StaticCall::class];
    }
    /**
     * @param StaticCall $node
     */
    public function refactor(Node $node): ?StaticCall
    {
        if (!$this->isName($node->name, 'splitPackageNameAndFilePath')) {
            return null;
        }
        if (!$this->isName($node->class, 'Symfony\Component\AssetMapper\ImportMap\ImportMapConfigReader')) {
            return null;
        }
        $node->class = new FullyQualified('Symfony\Component\AssetMapper\ImportMap\ImportMapEntry');
        return $node;
    }
}
