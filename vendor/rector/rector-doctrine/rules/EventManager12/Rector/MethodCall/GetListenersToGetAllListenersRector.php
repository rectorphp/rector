<?php

declare (strict_types=1);
namespace Rector\Doctrine\EventManager12\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\Doctrine\Enum\DoctrineClass;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/event-manager/blob/1.2.x/UPGRADE.md
 * @see https://github.com/symfony/symfony/pull/47858
 *
 * @see \Rector\Doctrine\Tests\EventManager12\Rector\MethodCall\GetListenersToGetAllListenersRector\GetListenersToGetAllListenersRectorTest
 */
final class GetListenersToGetAllListenersRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/event-manager', '>=1.2 <4.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace EventManager::getListeners() without event name with getAllListeners()', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\Common\EventManager;

function run(EventManager $eventManager)
{
    return $eventManager->getListeners();
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\Common\EventManager;

function run(EventManager $eventManager)
{
    return $eventManager->getAllListeners();
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if ($node->isPartialFunctionApplication() || $node->args !== []) {
            return null;
        }
        if (!$this->isName($node->name, 'getListeners')) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Doctrine\Common\EventManager'))) {
            return null;
        }
        // own getAllListeners() with lazy loading only since symfony/doctrine-bridge 4.4.48, 5.4.15 and 6.0.15
        if ($this->isObjectType($node->var, new ObjectType(DoctrineClass::CONTAINER_AWARE_EVENT_MANAGER))) {
            return null;
        }
        $node->name = new Identifier('getAllListeners');
        return $node;
    }
}
