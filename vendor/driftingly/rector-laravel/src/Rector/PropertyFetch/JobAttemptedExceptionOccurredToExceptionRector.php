<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\PropertyFetch;

use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\PropertyFetch;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\PropertyFetch\JobAttemptedExceptionOccurredToExceptionRector\JobAttemptedExceptionOccurredToExceptionRectorTest;
/**
 * @see JobAttemptedExceptionOccurredToExceptionRectorTest
 */
final class JobAttemptedExceptionOccurredToExceptionRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=13.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace JobAttempted::$exceptionOccurred with a null check on JobAttempted::$exception', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Queue\Events\JobAttempted;

function handle(JobAttempted $event)
{
    if ($event->exceptionOccurred) {
        // ...
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Queue\Events\JobAttempted;

function handle(JobAttempted $event)
{
    if ($event->exception !== null) {
        // ...
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [PropertyFetch::class];
    }
    /**
     * @param  PropertyFetch  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->getAttribute(AttributeKey::IS_BEING_ASSIGNED) === \true) {
            return null;
        }
        if (!$this->isName($node->name, 'exceptionOccurred')) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Illuminate\Queue\Events\JobAttempted'))) {
            return null;
        }
        return new NotIdentical(new PropertyFetch($node->var, 'exception'), $this->nodeFactory->createNull());
    }
}
