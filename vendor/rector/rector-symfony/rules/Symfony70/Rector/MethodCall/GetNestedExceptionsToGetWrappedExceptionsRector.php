<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony70\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/7.0/UPGRADE-7.0.md#messenger
 * @see \Rector\Symfony\Tests\Symfony70\Rector\MethodCall\GetNestedExceptionsToGetWrappedExceptionsRector\GetNestedExceptionsToGetWrappedExceptionsRectorTest
 */
final class GetNestedExceptionsToGetWrappedExceptionsRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/messenger', '>=6.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change HandlerFailedException getNestedExceptions() and getNestedExceptionOfClass() to array_values() of getWrappedExceptions()', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Messenger\Exception\HandlerFailedException;

function run(HandlerFailedException $exception)
{
    $exceptions = $exception->getNestedExceptions();
    $logicExceptions = $exception->getNestedExceptionOfClass(\LogicException::class);
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Messenger\Exception\HandlerFailedException;

function run(HandlerFailedException $exception)
{
    $exceptions = array_values($exception->getWrappedExceptions());
    $logicExceptions = array_values($exception->getWrappedExceptions(\LogicException::class));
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
    public function refactor(Node $node): ?Node
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (!$this->isNames($node->name, ['getNestedExceptions', 'getNestedExceptionOfClass'])) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Symfony\Component\Messenger\Exception\HandlerFailedException'))) {
            return null;
        }
        $node->name = new Identifier('getWrappedExceptions');
        return $this->nodeFactory->createFuncCall('array_values', [$node]);
    }
}
