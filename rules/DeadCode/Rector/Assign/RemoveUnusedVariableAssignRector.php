<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Assign;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeVisitor;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfo;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\DeadCode\NodeAnalyzer\ByRefArgAnalyzer;
use Rector\DeadCode\NodeAnalyzer\NoDiscardCallAnalyzer;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\NodeAnalyzer\VariableAnalyzer;
use Rector\NodeManipulator\StmtsManipulator;
use Rector\Php\ReservedKeywordAnalyzer;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\MethodName;
/**
 * @see \Rector\Tests\DeadCode\Rector\Assign\RemoveUnusedVariableAssignRector\RemoveUnusedVariableAssignRectorTest
 */
final class RemoveUnusedVariableAssignRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ReservedKeywordAnalyzer $reservedKeywordAnalyzer;
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    /**
     * @readonly
     */
    private VariableAnalyzer $variableAnalyzer;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private StmtsManipulator $stmtsManipulator;
    /**
     * @readonly
     */
    private NoDiscardCallAnalyzer $noDiscardCallAnalyzer;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
    /**
     * @readonly
     */
    private DocBlockUpdater $docBlockUpdater;
    /**
     * @readonly
     */
    private ByRefArgAnalyzer $byRefArgAnalyzer;
    /**
     * @var array<class-string<Expr>>
     */
    private const SIDE_EFFECT_NODE_TYPES = [Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PostInc::class, PreDec::class, PostDec::class, Yield_::class, YieldFrom::class, ShellExec::class, Print_::class, Eval_::class, Exit_::class, Throw_::class];
    public function __construct(ReservedKeywordAnalyzer $reservedKeywordAnalyzer, SideEffectNodeDetector $sideEffectNodeDetector, VariableAnalyzer $variableAnalyzer, BetterNodeFinder $betterNodeFinder, StmtsManipulator $stmtsManipulator, NoDiscardCallAnalyzer $noDiscardCallAnalyzer, ValueResolver $valueResolver, PhpDocInfoFactory $phpDocInfoFactory, DocBlockUpdater $docBlockUpdater, ByRefArgAnalyzer $byRefArgAnalyzer)
    {
        $this->reservedKeywordAnalyzer = $reservedKeywordAnalyzer;
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
        $this->variableAnalyzer = $variableAnalyzer;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->stmtsManipulator = $stmtsManipulator;
        $this->noDiscardCallAnalyzer = $noDiscardCallAnalyzer;
        $this->valueResolver = $valueResolver;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->docBlockUpdater = $docBlockUpdater;
        $this->byRefArgAnalyzer = $byRefArgAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove unused assigns to variables', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        $value = 5;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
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
        return [ClassMethod::class, Function_::class];
    }
    /**
     * @param ClassMethod|Function_ $node
     * @return \PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_|null
     */
    public function refactor(Node $node)
    {
        $stmts = $node->stmts;
        if ($stmts === null || $stmts === []) {
            return null;
        }
        $assignedVariableNamesByStmtPosition = $this->resolvedAssignedVariablesByStmtPosition($stmts);
        if ($assignedVariableNamesByStmtPosition === []) {
            return null;
        }
        // we cannot be sure here, deep walk only when there is a candidate to remove
        if ($this->shouldSkip($node)) {
            return null;
        }
        $hasChanged = \false;
        $callLikes = null;
        foreach ($assignedVariableNamesByStmtPosition as $stmtPosition => $variableName) {
            if ($this->stmtsManipulator->isVariableUsedInNextStmt($node, $stmtPosition + 1, $variableName)) {
                continue;
            }
            /** @var Expression<Assign> $currentStmt */
            $currentStmt = $stmts[$stmtPosition];
            /** @var Assign $assign */
            $assign = $currentStmt->expr;
            if ($this->isObjectWithDestructMethod($assign->expr)) {
                continue;
            }
            if ($this->isNullResetOfInternalObject($assign)) {
                continue;
            }
            // collected once, calls in inner closures and functions have their own variables
            $callLikes ??= $this->betterNodeFinder->findInstancesOfScoped($stmts, CallLike::class);
            if ($this->byRefArgAnalyzer->isPassedByReference($callLikes, $variableName)) {
                continue;
            }
            $hasSideEffect = $this->hasSideEffectInAssignedExpr($assign->expr);
            // expr with side effect is kept, so is its implicit call
            if (!$hasSideEffect && $this->hasImplicitCall($assign->expr)) {
                continue;
            }
            if ($hasSideEffect) {
                // clean safely
                $cleanAssignedExpr = $this->cleanCastedExpr($assign->expr);
                $newExpression = new Expression($cleanAssignedExpr);
                $this->mirrorComments($newExpression, $currentStmt);
                $this->removeVarTagOfRemovedVariable($newExpression, $variableName);
                $node->stmts[$stmtPosition] = $newExpression;
            } else {
                unset($node->stmts[$stmtPosition]);
            }
            $hasChanged = \true;
        }
        if ($hasChanged) {
            return $node;
        }
        return null;
    }
    private function removeVarTagOfRemovedVariable(Expression $expression, string $variableName): void
    {
        $phpDocInfo = $this->phpDocInfoFactory->createFromNode($expression);
        if (!$phpDocInfo instanceof PhpDocInfo) {
            return;
        }
        $varTagValueNode = $phpDocInfo->getVarTagValueNode();
        if (!$varTagValueNode instanceof VarTagValueNode) {
            return;
        }
        if (!in_array($varTagValueNode->variableName, ['', '$' . $variableName], \true)) {
            return;
        }
        $phpDocInfo->removeByType(VarTagValueNode::class, $varTagValueNode->variableName);
        $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($expression);
    }
    /**
     * e.g. $unused = clone $object; runs __clone() and $unused = [...$iterator]; runs the iterator
     */
    private function hasImplicitCall(Expr $expr): bool
    {
        // function body does not run on assign
        if ($expr instanceof FunctionLike) {
            return \false;
        }
        return array_any($this->betterNodeFinder->findInstancesOfScoped([$expr], [Clone_::class, ArrayItem::class]), function ($node): bool {
            if ($node instanceof ArrayItem) {
                return $node->unpack && !$this->getType($node->value)->isArray()->yes();
            }
            return !$this->getType($node->expr)->hasMethod(MethodName::CLONE)->no();
        });
    }
    private function isNullResetOfInternalObject(Assign $assign): bool
    {
        // resetting an internal PHP object to null releases the held resource/file handle,
        // e.g. $file = null on a SplFileObject/RecursiveDirectoryIterator/finfo
        if (!$this->valueResolver->isNull($assign->expr)) {
            return \false;
        }
        $varType = $this->getType($assign->var);
        if (!$varType instanceof ObjectType) {
            return \false;
        }
        $classReflection = $varType->getClassReflection();
        if (!$classReflection instanceof ClassReflection) {
            return \false;
        }
        return $classReflection->isBuiltin();
    }
    private function isObjectWithDestructMethod(Expr $expr): bool
    {
        $exprType = $this->getType($expr);
        if (!$exprType instanceof ObjectType) {
            return \false;
        }
        $classReflection = $exprType->getClassReflection();
        if (!$classReflection instanceof ClassReflection) {
            return \false;
        }
        return $classReflection->hasNativeMethod(MethodName::DESTRUCT);
    }
    private function cleanCastedExpr(Expr $expr): Expr
    {
        if (!$expr instanceof Cast) {
            return $expr;
        }
        return $this->cleanCastedExpr($expr->expr);
    }
    private function hasCallLikeInAssignExpr(Expr $expr): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($expr, \Closure::fromCallable([$this->sideEffectNodeDetector, 'detectCallExpr']));
    }
    /**
     * e.g. $unused = $used = 0; or $unused = $this->counter++; or $unused = yield $value;
     */
    private function hasSideEffectInAssignedExpr(Expr $expr): bool
    {
        // function body does not run on assign
        if ($expr instanceof FunctionLike) {
            return \false;
        }
        if ($this->hasCallLikeInAssignExpr($expr)) {
            return \true;
        }
        return $this->betterNodeFinder->findInstancesOfScoped([$expr], self::SIDE_EFFECT_NODE_TYPES) !== [];
    }
    /**
     * @param \PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_ $functionLike
     */
    private function shouldSkip($functionLike): bool
    {
        // nested closures have own scope, so their variables are not affected
        return (bool) $this->betterNodeFinder->findFirstInFunctionLikeScoped($functionLike, function (Node $node): bool {
            // included and evaluated code can read any variable
            if ($node instanceof Include_ || $node instanceof Eval_) {
                return \true;
            }
            if (!$node instanceof FuncCall) {
                return \false;
            }
            return $this->isNames($node, ['compact', 'get_defined_vars']);
        });
    }
    /**
     * @return string[]
     */
    private function collectAssignRefVariableNames(Stmt $stmt): array
    {
        if (!NodeGroup::isStmtAwareNode($stmt)) {
            return [];
        }
        $refVariableNames = [];
        $this->traverseNodesWithCallable($stmt, function (Node $subNode) use (&$refVariableNames): Node {
            if ($subNode instanceof AssignRef && $subNode->var instanceof Variable) {
                $refVariableNames[] = (string) $this->getName($subNode->var);
            }
            return $subNode;
        });
        return $refVariableNames;
    }
    /**
     * @param array<int, Stmt> $stmts
     * @return array<int, string>
     */
    private function resolvedAssignedVariablesByStmtPosition(array $stmts): array
    {
        $assignedVariableNamesByStmtPosition = [];
        $refVariableNames = [];
        foreach ($stmts as $key => $stmt) {
            if (!$stmt instanceof Expression) {
                $refVariableNames = array_merge($refVariableNames, $this->collectAssignRefVariableNames($stmt));
                continue;
            }
            if ($stmt->expr instanceof AssignRef && $stmt->expr->var instanceof Variable) {
                $refVariableNames[] = (string) $this->getName($stmt->expr->var);
            }
            if (!$stmt->expr instanceof Assign) {
                continue;
            }
            $this->traverseNodesWithCallable($stmt->expr->expr, function (Node $subNode) use (&$refVariableNames) {
                if ($subNode instanceof Class_ || $subNode instanceof Function_) {
                    return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
                }
                if (!$subNode instanceof Closure) {
                    return null;
                }
                foreach ($subNode->uses as $closureUse) {
                    if (!$closureUse->var instanceof Variable) {
                        continue;
                    }
                    if (!$closureUse->byRef) {
                        continue;
                    }
                    $refVariableNames[] = (string) $this->getName($closureUse->var);
                }
            });
            $assign = $stmt->expr;
            if (!$assign->var instanceof Variable) {
                continue;
            }
            $variableName = $this->getName($assign->var);
            if (!is_string($variableName)) {
                continue;
            }
            if ($this->reservedKeywordAnalyzer->isNativeVariable($variableName)) {
                continue;
            }
            if ($this->shouldSkipVariable($assign->var, $variableName, $refVariableNames)) {
                continue;
            }
            if ($this->noDiscardCallAnalyzer->isNoDiscardCall($assign->expr)) {
                continue;
            }
            $assignedVariableNamesByStmtPosition[$key] = $variableName;
        }
        return $assignedVariableNamesByStmtPosition;
    }
    /**
     * @param string[] $refVariableNames
     */
    private function shouldSkipVariable(Variable $variable, string $variableName, array $refVariableNames): bool
    {
        if ($this->variableAnalyzer->isStaticOrGlobal($variable)) {
            return \true;
        }
        if ($this->variableAnalyzer->isUsedByReference($variable)) {
            return \true;
        }
        return in_array($variableName, $refVariableNames, \true);
    }
}
