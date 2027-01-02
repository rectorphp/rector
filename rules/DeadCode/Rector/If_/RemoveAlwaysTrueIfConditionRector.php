<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\If_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeVisitor;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\IntersectionType;
use Rector\DeadCode\NodeAnalyzer\RememberedCallAnalyzer;
use Rector\DeadCode\NodeAnalyzer\SafeLeftTypeBooleanAndOrAnalyzer;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\NodeAnalyzer\VariableAnalyzer;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\If_\RemoveAlwaysTrueIfConditionRector\RemoveAlwaysTrueIfConditionRectorTest
 */
final class RemoveAlwaysTrueIfConditionRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private SafeLeftTypeBooleanAndOrAnalyzer $safeLeftTypeBooleanAndOrAnalyzer;
    /**
     * @readonly
     */
    private VariableAnalyzer $variableAnalyzer;
    /**
     * @readonly
     */
    private RememberedCallAnalyzer $rememberedCallAnalyzer;
    /**
     * Functions that depend on runtime state (autoloading, eval(), loaded extensions, files on the disk).
     * PHPStan may narrow their result to a constant true, but it can change at runtime,
     * so the condition must not be treated as always true.
     *
     * @var string[]
     */
    private const RUNTIME_STATE_FUNCTIONS = ['class_exists', 'interface_exists', 'trait_exists', 'enum_exists', 'function_exists', 'method_exists', 'property_exists', 'defined', 'extension_loaded', 'file_exists', 'is_dir', 'is_file', 'is_link', 'is_readable', 'is_writable', 'is_writeable', 'is_executable'];
    public function __construct(ExprAnalyzer $exprAnalyzer, BetterNodeFinder $betterNodeFinder, SafeLeftTypeBooleanAndOrAnalyzer $safeLeftTypeBooleanAndOrAnalyzer, VariableAnalyzer $variableAnalyzer, RememberedCallAnalyzer $rememberedCallAnalyzer)
    {
        $this->exprAnalyzer = $exprAnalyzer;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->safeLeftTypeBooleanAndOrAnalyzer = $safeLeftTypeBooleanAndOrAnalyzer;
        $this->variableAnalyzer = $variableAnalyzer;
        $this->rememberedCallAnalyzer = $rememberedCallAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove if condition that is always true', [new CodeSample(<<<'CODE_SAMPLE'
final class SomeClass
{
    public function go()
    {
        if (1 === 1) {
            return 'yes';
        }

        return 'no';
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeClass
{
    public function go()
    {
        return 'yes';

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
     * @return int|null|Stmt[]|If_
     */
    public function refactor(Node $node)
    {
        if ($node->else instanceof Else_) {
            return null;
        }
        // not just one if
        if ($node->elseifs !== []) {
            return null;
        }
        if ($this->getFile()->containsHTML()) {
            return null;
        }
        // types inside a trait are resolved without the class using it, so they are unreliable
        $scope = ScopeFetcher::fetch($node);
        $classReflection = $scope->getClassReflection();
        if ($classReflection instanceof ClassReflection && $classReflection->isTrait()) {
            return null;
        }
        // a closure can be bound to another object, so the type of $this is unreliable
        if ($scope->isInAnonymousFunction() && $this->hasThisInstanceof($node->cond)) {
            return null;
        }
        // value can be changed from outside, e.g. after a closure is created
        if ($this->hasByRefVariable($node->cond)) {
            return null;
        }
        if ($node->cond instanceof BooleanAnd) {
            return $this->refactorIfWithBooleanAnd($node);
        }
        if ($this->shouldSkipExpr($node->cond)) {
            return null;
        }
        $conditionStaticType = $this->nodeTypeResolver->getNativeType($node->cond);
        if (!$conditionStaticType->isTrue()->yes()) {
            return null;
        }
        if ($this->shouldSkipFromVariable($node->cond, $scope)) {
            return null;
        }
        $hasAssign = (bool) $this->betterNodeFinder->findFirstInstanceOf($node->cond, Assign::class);
        if ($hasAssign) {
            return null;
        }
        $type = $scope->getNativeType($node->cond);
        if (!$type->isTrue()->yes()) {
            return null;
        }
        if ($this->isVariableChangedInLoop($node, $node->cond)) {
            return null;
        }
        if ($this->rememberedCallAnalyzer->hasVariableOfRememberedCall($node, $node->cond)) {
            return null;
        }
        if ($this->isVariableChangedByInclude($node, $node->cond)) {
            return null;
        }
        if ($node->stmts === []) {
            return NodeVisitor::REMOVE_NODE;
        }
        // keep original comments
        if ($node->getComments() !== []) {
            $node->stmts[0]->setAttribute(AttributeKey::COMMENTS, array_merge($node->getComments(), $node->stmts[0]->getComments()));
        }
        return $node->stmts;
    }
    /**
     * The variable can be changed later in the loop, and the scope can miss it: a wrong docblock makes the code unreachable, e.g.
     *
     * if ($this->findError($item)) { // @return Exception, but it can return null
     *     continue;
     * }
     *
     * $isFound = true;
     */
    private function isVariableChangedInLoop(If_ $if, Expr $expr): bool
    {
        /** @var string[] $loopAssignedVariableNames */
        $loopAssignedVariableNames = $if->getAttribute(AttributeKey::LOOP_ASSIGNED_VARIABLE_NAMES, []);
        if ($loopAssignedVariableNames === []) {
            return \false;
        }
        return (bool) $this->betterNodeFinder->findFirst($expr, static fn(Node $node): bool => $node instanceof Variable && is_string($node->name) && in_array($node->name, $loopAssignedVariableNames, \true));
    }
    /**
     * The included file shares the variables of the current scope, so it can change them
     */
    private function isVariableChangedByInclude(If_ $if, Expr $expr): bool
    {
        if (!$this->betterNodeFinder->hasInstancesOf($expr, [Variable::class])) {
            return \false;
        }
        // cheap check first, most of files have no include
        if (preg_match('#\b(include|require)(_once)?\b#i', $this->getFile()->getFileContent()) !== 1) {
            return \false;
        }
        // a new node has no position, so its scope is not known
        if ($if->getStartTokenPos() < 0) {
            return \true;
        }
        $newStmts = $this->getFile()->getNewStmts();
        $functionLikes = $this->betterNodeFinder->find($newStmts, static fn(Node $node): bool => $node instanceof FunctionLike && $node->getStartTokenPos() <= $if->getStartTokenPos() && $node->getEndTokenPos() >= $if->getEndTokenPos());
        // the last one is the closest one
        $functionLike = array_pop($functionLikes);
        $scopeNodes = $functionLike instanceof FunctionLike ? [$functionLike] : $newStmts;
        return $this->betterNodeFinder->findInstancesOfScoped($scopeNodes, Include_::class) !== [];
    }
    private function hasThisInstanceof(Expr $expr): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($expr, fn(Node $node): bool => $node instanceof Instanceof_ && $node->expr instanceof Variable && $this->isName($node->expr, 'this'));
    }
    private function hasByRefVariable(Expr $expr): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($expr, fn(Node $node): bool => $node instanceof Variable && $this->variableAnalyzer->isUsedByReference($node));
    }
    private function shouldSkipFromVariable(Expr $expr, Scope $scope): bool
    {
        /** @var Variable[] $variables */
        $variables = $this->betterNodeFinder->findInstancesOf($expr, [Variable::class]);
        foreach ($variables as $variable) {
            // maybe undefined variable is treated as null on some code paths, so the condition is not always true
            $variableName = $this->getName($variable);
            if (is_string($variableName) && !$scope->hasVariableType($variableName)->yes()) {
                return \true;
            }
            if ($this->exprAnalyzer->isNonTypedFromParam($variable)) {
                return \true;
            }
            $type = $this->nodeTypeResolver->getNativeType($variable);
            if ($type instanceof IntersectionType) {
                foreach ($type->getTypes() as $subType) {
                    if ($subType->isArray()->yes()) {
                        return \true;
                    }
                }
            }
        }
        return \false;
    }
    private function shouldSkipExpr(Expr $expr): bool
    {
        return $this->betterNodeFinder->findFirst($expr, function (Node $node): bool {
            if ($node instanceof PropertyFetch || $node instanceof StaticPropertyFetch || $node instanceof ArrayDimFetch || $node instanceof MethodCall || $node instanceof StaticCall) {
                return \true;
            }
            // global constant value can differ per environment, e.g. APP_DEBUG
            if ($node instanceof ConstFetch && !$this->isNames($node, ['true', 'false', 'null'])) {
                return \true;
            }
            return $node instanceof FuncCall && $this->isNames($node, self::RUNTIME_STATE_FUNCTIONS);
        }) instanceof Node;
    }
    private function refactorIfWithBooleanAnd(If_ $if): ?If_
    {
        if (!$if->cond instanceof BooleanAnd) {
            return null;
        }
        $booleanAnd = $if->cond;
        if ($this->shouldSkipExpr($booleanAnd->left)) {
            return null;
        }
        $leftType = $this->getNativeType($booleanAnd->left);
        if (!$leftType->isTrue()->yes()) {
            return null;
        }
        if (!$this->safeLeftTypeBooleanAndOrAnalyzer->isSafe($booleanAnd)) {
            return null;
        }
        if ($this->isVariableChangedInLoop($if, $booleanAnd->left)) {
            return null;
        }
        if ($this->rememberedCallAnalyzer->hasVariableOfRememberedCall($if, $booleanAnd->left)) {
            return null;
        }
        if ($this->isVariableChangedByInclude($if, $booleanAnd->left)) {
            return null;
        }
        $if->cond = $booleanAnd->right;
        return $if;
    }
}
