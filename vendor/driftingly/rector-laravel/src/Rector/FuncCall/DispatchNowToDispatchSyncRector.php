<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\FuncCall\DispatchNowToDispatchSyncRector\DispatchNowToDispatchSyncRectorTest;
/**
 * dispatchSync() sends ShouldQueue jobs through the sync queue. That serializes the job and drops the handle() result,
 * so these jobs use the dispatcher, where dispatchNow() still exists.
 *
 * @see https://laravel.com/docs/10.x/upgrade#dispatch-now
 * @see DispatchNowToDispatchSyncRectorTest
 */
final class DispatchNowToDispatchSyncRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const BUS_FACADE = 'Illuminate\Support\Facades\Bus';
    /**
     * @var string
     */
    private const DISPATCHABLE_TRAIT = 'Illuminate\Foundation\Bus\Dispatchable';
    /**
     * @var string
     */
    private const DISPATCHES_JOBS_TRAIT = 'Illuminate\Foundation\Bus\DispatchesJobs';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=10.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change removed dispatch_now() and dispatchNow() to dispatch_sync() and dispatchSync(), or to the dispatcher for ShouldQueue jobs to keep their result', [new CodeSample(<<<'CODE_SAMPLE'
dispatch_now(new SomeJob());
$result = dispatch_now(new SomeShouldQueueJob());
CODE_SAMPLE
, <<<'CODE_SAMPLE'
dispatch_sync(new SomeJob());
$result = app(\Illuminate\Bus\Dispatcher::class)->dispatchNow(new SomeShouldQueueJob());
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [FuncCall::class, MethodCall::class, StaticCall::class];
    }
    /**
     * @param  FuncCall|MethodCall|StaticCall  $node
     * @return \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall|null
     */
    public function refactor(Node $node)
    {
        if ($node instanceof FuncCall) {
            if (!$this->isName($node, 'dispatch_now')) {
                return null;
            }
            if ($this->isShouldQueueArg($node)) {
                return $this->createDispatcherCall($node->args);
            }
            $node->name = new Name('dispatch_sync');
            return $node;
        }
        if (!$this->isName($node->name, 'dispatchNow')) {
            return null;
        }
        $caller = $node instanceof StaticCall ? $node->class : $node->var;
        if ($this->isObjectType($caller, new ObjectType(self::DISPATCHABLE_TRAIT))) {
            // the arguments are for the job constructor
            if ($node instanceof StaticCall && !$node->isFirstClassCallable() && $this->isShouldQueue($caller)) {
                // Dispatchable::dispatchNow() creates "new static()", self and parent calls included
                $jobClass = $node->class instanceof Name && $node->class->isSpecialClassName() ? new Name('static') : $node->class;
                $new = new New_($jobClass, $node->args);
                return $this->createDispatcherCall([new Arg($new)]);
            }
        } elseif ($this->isObjectType($caller, new ObjectType(self::BUS_FACADE)) || $this->isObjectType($caller, new ObjectType(self::DISPATCHES_JOBS_TRAIT))) {
            if ($this->isShouldQueueArg($node)) {
                return $this->createDispatcherCall($node->args);
            }
        } else {
            return null;
        }
        $node->name = new Identifier('dispatchSync');
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function isShouldQueueArg($call): bool
    {
        $jobArg = $call->args[0] ?? null;
        return $jobArg instanceof Arg && !$jobArg->unpack && $this->isShouldQueue($jobArg->value);
    }
    /**
     * @param \PhpParser\Node\Expr|\PhpParser\Node\Name $job
     */
    private function isShouldQueue($job): bool
    {
        return (new ObjectType('Illuminate\Contracts\Queue\ShouldQueue'))->isSuperTypeOf($this->getType($job))->yes();
    }
    /**
     * @param  array<Arg|Node\VariadicPlaceholder|Node\ArgPlaceholder>  $args
     */
    private function createDispatcherCall(array $args): MethodCall
    {
        $dispatcherClassConstFetch = $this->nodeFactory->createClassConstFetch('Illuminate\Bus\Dispatcher', 'class');
        $appFuncCall = $this->nodeFactory->createFuncCall('app', [$dispatcherClassConstFetch]);
        return new MethodCall($appFuncCall, 'dispatchNow', $args);
    }
}
