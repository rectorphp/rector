<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use Countable;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectCountToHaveCountRector\ExpectCountToHaveCountRectorTest
 */
final class ExpectCountToHaveCountRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ExpectChainAnalyzer $expectChainAnalyzer;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer, ReflectionProvider $reflectionProvider)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
        $this->reflectionProvider = $reflectionProvider;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expect(count($items))->toBe() to expect($items)->toHaveCount(), also for sizeof() and a Countable count()', [new CodeSample(<<<'CODE_SAMPLE'
expect(count($items))->toBe(2);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($items)->toHaveCount(2);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class, Return_::class, ArrowFunction::class];
    }
    /**
     * @param Expression|Return_|ArrowFunction $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->expr instanceof Expr) {
            return null;
        }
        $hasChanged = \false;
        foreach ($this->expectChainAnalyzer->findLastMatchers($node->expr) as $methodCall) {
            if ($this->refactorToBe($methodCall)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorToBe(MethodCall $methodCall): bool
    {
        if (!$this->expectChainAnalyzer->isToBeCall($methodCall)) {
            return \false;
        }
        $valueCall = $this->expectChainAnalyzer->matchValueCall($methodCall);
        if ($valueCall === null || $valueCall->isFirstClassCallable()) {
            return \false;
        }
        $countable = $this->matchCountable($valueCall->getArgs()[0]->value);
        if (!$countable instanceof Expr) {
            return \false;
        }
        $valueCall->args[0] = new Arg($countable);
        $methodCall->name = new Identifier('toHaveCount');
        return \true;
    }
    private function matchCountable(Expr $expr): ?Expr
    {
        // toHaveCount() counts a Countable object with its count() method
        if ($expr instanceof MethodCall) {
            if (!$this->isName($expr->name, 'count') || $expr->isFirstClassCallable() || $expr->getArgs() !== []) {
                return null;
            }
            if ($this->isRootedInMagicStaticCall($expr->var)) {
                return null;
            }
            $isCountable = (new ObjectType(Countable::class))->isSuperTypeOf($this->getType($expr->var))->yes();
            return $isCountable ? $expr->var : null;
        }
        if (!$expr instanceof FuncCall || !$this->isNames($expr, ['count', 'sizeof'])) {
            return null;
        }
        // count($items, COUNT_RECURSIVE) counts nested items too
        if (!$this->expectChainAnalyzer->hasPositionalArgs($expr) || count($expr->getArgs()) !== 1) {
            return null;
        }
        return $expr->getArgs()[0]->value;
    }
    /**
     * A static call the class does not declare may return another type than its @mixin says, e.g. User::where()
     */
    private function isRootedInMagicStaticCall(Expr $expr): bool
    {
        while ($expr instanceof MethodCall) {
            $expr = $expr->var;
        }
        if (!$expr instanceof StaticCall) {
            return \false;
        }
        $methodName = $this->getName($expr->name);
        if (!$expr->class instanceof Name || $methodName === null) {
            return \true;
        }
        $className = $this->getName($expr->class);
        if (!$this->reflectionProvider->hasClass($className)) {
            return \true;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        return !$classReflection->hasNativeMethod($methodName) || !$classReflection->getNativeMethod($methodName)->isStatic();
    }
}
