<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\Rector\StaticCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.2/UPGRADE-8.2.md#filesystem
 * @see \Rector\Symfony\Tests\Symfony82\Rector\StaticCall\EmptyBasePathToRootRector\EmptyBasePathToRootRectorTest
 */
final class EmptyBasePathToRootRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/filesystem', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated empty base path of Path::isBasePath() with "/"', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Filesystem\Path;

$isBasePath = Path::isBasePath('', $path);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Filesystem\Path;

$isBasePath = Path::isBasePath('/', $path);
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
        if (!$this->isName($node->class, 'Symfony\Component\Filesystem\Path')) {
            return null;
        }
        if (!$this->isName($node->name, 'isBasePath')) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $firstArg = $node->getArgs()[0] ?? null;
        if (!$firstArg instanceof Arg || $firstArg->name instanceof Identifier) {
            return null;
        }
        if (!$firstArg->value instanceof String_ || $firstArg->value->value !== '') {
            return null;
        }
        $firstArg->value = new String_('/');
        return $node;
    }
}
