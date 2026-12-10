<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm27\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/orm/pull/7701
 * @see \Rector\Doctrine\Tests\Orm27\Rector\MethodCall\UseResultCacheToEnableResultCacheRector\UseResultCacheToEnableResultCacheRectorTest
 */
final class UseResultCacheToEnableResultCacheRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ValueResolver $valueResolver)
    {
        $this->valueResolver = $valueResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change deprecated Query useResultCache() to enableResultCache() or disableResultCache()', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\AbstractQuery;

function run(AbstractQuery $query)
{
    $query->useResultCache(true, 3600, 'some_id');
    $query->useResultCache(false);
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ORM\AbstractQuery;

function run(AbstractQuery $query)
{
    $query->enableResultCache(3600, 'some_id');
    $query->disableResultCache();
}
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=2.7');
    }
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if (!$this->isName($node->name, 'useResultCache')) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $args = $node->getArgs();
        if ($args === []) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Doctrine\ORM\AbstractQuery'))) {
            return null;
        }
        if ($this->valueResolver->isTrue($args[0]->value)) {
            $node->name = new Identifier('enableResultCache');
            $node->args = array_slice($args, 1);
            return $node;
        }
        if ($this->valueResolver->isFalse($args[0]->value)) {
            $node->name = new Identifier('disableResultCache');
            $node->args = [];
            return $node;
        }
        return null;
    }
}
