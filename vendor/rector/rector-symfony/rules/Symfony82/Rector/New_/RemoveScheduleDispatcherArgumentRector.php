<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.2/UPGRADE-8.2.md#scheduler
 * @see \Rector\Symfony\Tests\Symfony82\Rector\New_\RemoveScheduleDispatcherArgumentRector\RemoveScheduleDispatcherArgumentRectorTest
 */
final class RemoveScheduleDispatcherArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/scheduler', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated event dispatcher argument of Schedule constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Scheduler\Schedule;

$schedule = new Schedule($dispatcher);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Scheduler\Schedule;

$schedule = new Schedule();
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
        if (!$this->isName($node->class, 'Symfony\Component\Scheduler\Schedule')) {
            return null;
        }
        if (count($node->args) !== 1) {
            return null;
        }
        $node->args = [];
        return $node;
    }
}
