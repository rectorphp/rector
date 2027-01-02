<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\If_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\If_;
use PHPStan\Analyser\MutatingScope;
use PHPStan\Reflection\Native\NativeFunctionReflection;
use Rector\DeadCode\NodeAnalyzer\RememberedCallAnalyzer;
use Rector\DeadCode\NodeAnalyzer\SafeLeftTypeBooleanAndOrAnalyzer;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\If_\ReduceAlwaysFalseIfOrRector\ReduceAlwaysFalseIfOrRectorTest
 */
final class ReduceAlwaysFalseIfOrRector extends AbstractRector
{
    /**
     * @readonly
     */
    private SafeLeftTypeBooleanAndOrAnalyzer $safeLeftTypeBooleanAndOrAnalyzer;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private RememberedCallAnalyzer $rememberedCallAnalyzer;
    public function __construct(SafeLeftTypeBooleanAndOrAnalyzer $safeLeftTypeBooleanAndOrAnalyzer, BetterNodeFinder $betterNodeFinder, ReflectionResolver $reflectionResolver, RememberedCallAnalyzer $rememberedCallAnalyzer)
    {
        $this->safeLeftTypeBooleanAndOrAnalyzer = $safeLeftTypeBooleanAndOrAnalyzer;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->reflectionResolver = $reflectionResolver;
        $this->rememberedCallAnalyzer = $rememberedCallAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Reduce always false in a `if (a || b)` condition', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run(int $number)
    {
        if (! is_int($number) || $number > 50) {
            return 'yes';
        }

        return 'no';
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run(int $number)
    {
        if ($number > 50) {
            return 'yes';
        }

        return 'no';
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
        return [If_::class];
    }
    /**
     * @param If_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->cond instanceof BooleanOr) {
            return null;
        }
        $booleanOr = $node->cond;
        $conditionStaticType = $this->getType($booleanOr->left);
        if (!$conditionStaticType->isFalse()->yes()) {
            return null;
        }
        if (!$this->safeLeftTypeBooleanAndOrAnalyzer->isSafe($booleanOr)) {
            return null;
        }
        if ($this->rememberedCallAnalyzer->hasVariableOfRememberedCall($node, $booleanOr->left)) {
            return null;
        }
        if (!$this->isFalseByNativeTypes($booleanOr->left)) {
            return null;
        }
        $node->cond = $booleanOr->right;
        return $node;
    }
    /**
     * Docblock types like int<2, 36> are not checked at runtime, so resolve the condition with native types only
     */
    private function isFalseByNativeTypes(Expr $expr): bool
    {
        $scope = ScopeFetcher::fetch($expr);
        if (!$scope instanceof MutatingScope) {
            return \false;
        }
        $nativeScope = $scope;
        /** @var array<Variable|CallLike> $subExprs */
        $subExprs = $this->betterNodeFinder->find($expr, fn(Node $node): bool => $node instanceof Variable || $node instanceof CallLike && !$this->isNativeFuncCall($node));
        // inner first, as assign of a variable resets types of calls on it
        foreach (array_reverse($subExprs) as $subExpr) {
            $nativeType = $scope->getNativeType($subExpr);
            if (!$nativeType->equals($scope->getType($subExpr))) {
                $nativeScope = $nativeScope->assignExpression($subExpr, $nativeType, $nativeType);
            }
        }
        return $nativeScope->getType($expr)->isFalse()->yes();
    }
    /**
     * Return type of a native function is reliable and depends on its args, e.g. is_int($value)
     */
    private function isNativeFuncCall(CallLike $callLike): bool
    {
        if (!$callLike instanceof FuncCall) {
            return \false;
        }
        $functionReflection = $this->reflectionResolver->resolveFunctionLikeReflectionFromCall($callLike);
        return $functionReflection instanceof NativeFunctionReflection;
    }
}
