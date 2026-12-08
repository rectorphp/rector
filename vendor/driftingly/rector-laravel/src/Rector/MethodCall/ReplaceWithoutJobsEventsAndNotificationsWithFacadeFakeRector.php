<?php

namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\ReplaceWithoutJobsEventsAndNotificationsWithFacadeFakeRector\ReplaceWithoutJobsEventsAndNotificationsWithFacadeFakeRectorTest;
/**
 * @see ReplaceWithoutJobsEventsAndNotificationsWithFacadeFakeRectorTest
 */
final class ReplaceWithoutJobsEventsAndNotificationsWithFacadeFakeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=10.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace `withoutJobs`, `withoutEvents` and `withoutNotifications` with Facade `fake`', [new CodeSample(<<<'CODE_SAMPLE'
$this->withoutJobs();
$this->withoutEvents();
$this->withoutNotifications();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
\Illuminate\Support\Facades\Bus::fake();
\Illuminate\Support\Facades\Event::fake();
\Illuminate\Support\Facades\Notification::fake();
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param  MethodCall  $node
     */
    public function refactor(Node $node): ?StaticCall
    {
        if (!$this->isNames($node->name, ['withoutJobs', 'withoutEvents', 'withoutNotifications'])) {
            return null;
        }
        if (!$node->name instanceof Identifier) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Illuminate\Foundation\Testing\TestCase'))) {
            return null;
        }
        switch ($node->name->name) {
            case 'withoutJobs':
                $facade = 'Bus';
                break;
            case 'withoutEvents':
                $facade = 'Event';
                break;
            case 'withoutNotifications':
                $facade = 'Notification';
                break;
            default:
                $facade = null;
                break;
        }
        if ($facade === null) {
            return null;
        }
        return $this->nodeFactory->createStaticCall('Illuminate\Support\Facades\\' . $facade, 'fake');
    }
}
