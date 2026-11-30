<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name\FullyQualified;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * NativeParser relies on the PHP 8.4 Dom API.
 *
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#htmlsanitizer
 * @see \Rector\Symfony\Tests\Symfony80\Rector\New_\MastermindsParserToNativeParserRector\MastermindsParserToNativeParserRectorTest
 */
final class MastermindsParserToNativeParserRector extends AbstractRector implements ComposerPackageConstraintInterface, MinPhpVersionInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/html-sanitizer', '>=7.4');
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_84;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated MastermindsParser with NativeParser', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\HtmlSanitizer\Parser\MastermindsParser;

$parser = new MastermindsParser();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$parser = new \Symfony\Component\HtmlSanitizer\Parser\NativeParser();
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [New_::class];
    }
    /**
     * @param New_ $node
     */
    public function refactor(Node $node): ?New_
    {
        if (!$this->isName($node->class, 'Symfony\Component\HtmlSanitizer\Parser\MastermindsParser')) {
            return null;
        }
        // custom Masterminds options have no NativeParser equivalent
        if ($node->args !== []) {
            return null;
        }
        $node->class = new FullyQualified('Symfony\Component\HtmlSanitizer\Parser\NativeParser');
        return $node;
    }
}
