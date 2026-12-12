<?php

namespace RectorLaravel\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Broker\ClassNotFoundException;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ClosureType;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\StaticTypeMapper\ValueObject\Type\AliasedObjectType;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\FuncCall\DispatchNonShouldQueueToDispatchSyncRector\DispatchNonShouldQueueToDispatchSyncRectorTest;
/**
 * @see DispatchNonShouldQueueToDispatchSyncRectorTest
 */
final class DispatchNonShouldQueueToDispatchSyncRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @var string
     */
    private const SHOULD_QUEUE_INTERFACE = 'Illuminate\Contracts\Queue\ShouldQueue';
    /**
     * @var string
     */
    private const BUS_FACADE = 'Illuminate\Support\Facades\Bus';
    /**
     * @var string
     */
    private const DISPATCHER_INTERFACE = 'Illuminate\Contracts\Bus\Dispatcher';
    /**
     * @var string
     */
    private const DISPATCHABLE_TRAIT = 'Illuminate\Foundation\Bus\Dispatchable';
    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=10.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Dispatch non ShouldQueue jobs to dispatchSync', [new CodeSample(<<<'CODE_SAMPLE'
dispatch(new SomeJob());
Bus::dispatch(new SomeJob());
$this->dispatch(new SomeJob());
CODE_SAMPLE
, <<<'CODE_SAMPLE'
dispatch_sync(new SomeJob());
Bus::dispatchSync(new SomeJob());
$this->dispatchSync(new SomeJob());
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [Expression::class];
    }
    /**
     * Only standalone statements are changed, as dispatch_sync() returns the handler result, not PendingDispatch
     *
     * @param  Expression  $node
     */
    public function refactor(Node $node): ?Expression
    {
        $call = $node->expr;
        if (!$call instanceof FuncCall && !$call instanceof MethodCall && !$call instanceof StaticCall) {
            return null;
        }
        if (!$this->isDispatchCall($call) || count($call->args) !== 1) {
            return null;
        }
        if ($call instanceof MethodCall && !$this->isDispatchablesCall($call) && !$this->isCallOnDispatcherContract($call)) {
            return null;
        }
        if ($call instanceof StaticCall && !$this->isCallOnBusFacade($call)) {
            return null;
        }
        if (!$this->processCall($call)) {
            return null;
        }
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function isDispatchCall($call): bool
    {
        if ($call instanceof FuncCall) {
            return $this->isName($call, 'dispatch');
        }
        return $call->name instanceof Identifier && $this->isName($call->name, 'dispatch');
    }
    /**
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function processCall($call): bool
    {
        if (!$call->args[0] instanceof Arg) {
            return \false;
        }
        $argument = $call->args[0]->value;
        if ($argument instanceof Closure || $argument instanceof ArrowFunction || $this->getType($argument) instanceof ClosureType) {
            // Queued closures can only be dispatched from the helper
            if (!$call instanceof StaticCall) {
                return \false;
            }
        } elseif (!$this->isProvablyNotShouldQueue($argument)) {
            return \false;
        }
        $call->name = $call instanceof FuncCall ? new Name('dispatch_sync') : new Identifier('dispatchSync');
        return \true;
    }
    private function isProvablyNotShouldQueue(Expr $expr): bool
    {
        // `new static()` resolves to a non-existing "static" class, so resolve the class name instead
        $type = $expr instanceof New_ && $expr->class instanceof Name && $expr->class->isSpecialClassName() ? $this->getType($expr->class) : $this->getType($expr);
        $classNames = $type instanceof AliasedObjectType ? [$type->getFullyQualifiedName()] : $type->getObjectClassNames();
        // mixed, unions with non-objects or plain "object" cannot be proven
        if ($classNames === [] || !$type->isObject()->yes()) {
            return \false;
        }
        foreach ($classNames as $className) {
            if (!$this->reflectionProvider->hasClass($className)) {
                return \false;
            }
            if ($this->reflectionProvider->getClass($className)->implementsInterface(self::SHOULD_QUEUE_INTERFACE)) {
                return \false;
            }
        }
        return \true;
    }
    private function isDispatchablesCall(MethodCall $methodCall): bool
    {
        $type = $this->getType($methodCall->var);
        if (!$type->isObject()->yes()) {
            return \false;
        }
        $objectClassNames = $type->getObjectClassNames();
        if (count($objectClassNames) !== 1) {
            return \false;
        }
        try {
            // Will trigger ClassNotFoundException if the class definition is not found
            $reflection = $this->reflectionProvider->getClass($objectClassNames[0]);
            if ($reflection->hasTraitUse(self::DISPATCHABLE_TRAIT)) {
                return \true;
            }
        } catch (ClassNotFoundException $exception) {
        }
        return \false;
    }
    private function isCallOnBusFacade(StaticCall $staticCall): bool
    {
        return $this->isName($staticCall->class, self::BUS_FACADE);
    }
    private function isCallOnDispatcherContract(MethodCall $methodCall): bool
    {
        return $this->isObjectType($methodCall->var, new ObjectType(self::DISPATCHER_INTERFACE));
    }
}
