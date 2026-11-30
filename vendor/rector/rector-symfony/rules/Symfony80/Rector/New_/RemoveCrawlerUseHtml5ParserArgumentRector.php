<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#domcrawler
 * @see \Rector\Symfony\Tests\Symfony80\Rector\New_\RemoveCrawlerUseHtml5ParserArgumentRector\RemoveCrawlerUseHtml5ParserArgumentRectorTest
 */
final class RemoveCrawlerUseHtml5ParserArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface, MinPhpVersionInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/dom-crawler', '>=7.4');
    }
    /**
     * Below PHP 8.4 the flag still switches between libxml and masterminds/html5 parser
     */
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_84;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated $useHtml5Parser argument of Crawler constructor, the native HTML5 parser is always used', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\DomCrawler\Crawler;

$crawler = new Crawler($html, $uri, null, false);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\DomCrawler\Crawler;

$crawler = new Crawler($html, $uri, null);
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
        if (!$this->isName($node->class, 'Symfony\Component\DomCrawler\Crawler')) {
            return null;
        }
        foreach ($node->args as $position => $arg) {
            if (!$arg instanceof Arg) {
                continue;
            }
            $isUseHtml5ParserArg = $arg->name instanceof Identifier ? $this->isName($arg->name, 'useHtml5Parser') : $position === 3;
            if (!$isUseHtml5ParserArg) {
                continue;
            }
            unset($node->args[$position]);
            $node->args = array_values($node->args);
            return $node;
        }
        return null;
    }
}
