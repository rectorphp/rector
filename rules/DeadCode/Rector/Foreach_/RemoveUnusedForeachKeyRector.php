<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Foreach_;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use PHPStan\Reflection\ParametersAcceptorSelector;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfo;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\DeadCode\NodeAnalyzer\ExprUsedInNodeAnalyzer;
use Rector\NodeAnalyzer\VariableAnalyzer;
use Rector\NodeManipulator\StmtsManipulator;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\FileNode;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\Foreach_\RemoveUnusedForeachKeyRector\RemoveUnusedForeachKeyRectorTest
 */
final class RemoveUnusedForeachKeyRector extends AbstractRector
{
    /**
     * @readonly
     */
    private NodeFinder $nodeFinder;
    /**
     * @readonly
     */
    private StmtsManipulator $stmtsManipulator;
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
    private ExprUsedInNodeAnalyzer $exprUsedInNodeAnalyzer;
    /**
     * @readonly
     */
    private VariableAnalyzer $variableAnalyzer;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    public function __construct(NodeFinder $nodeFinder, StmtsManipulator $stmtsManipulator, PhpDocInfoFactory $phpDocInfoFactory, DocBlockUpdater $docBlockUpdater, ExprUsedInNodeAnalyzer $exprUsedInNodeAnalyzer, VariableAnalyzer $variableAnalyzer, ReflectionResolver $reflectionResolver)
    {
        $this->nodeFinder = $nodeFinder;
        $this->stmtsManipulator = $stmtsManipulator;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->docBlockUpdater = $docBlockUpdater;
        $this->exprUsedInNodeAnalyzer = $exprUsedInNodeAnalyzer;
        $this->variableAnalyzer = $variableAnalyzer;
        $this->reflectionResolver = $reflectionResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove unused key in foreach', [new CodeSample(<<<'CODE_SAMPLE'
$items = [];
foreach ($items as $key => $value) {
    $result = $value;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$items = [];
foreach ($items as $value) {
    $result = $value;
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return NodeGroup::STMTS_AWARE_SCOPES;
    }
    /**
     * @param ClassMethod|Function_|Closure|FileNode $node
     */
    public function refactor(Node $node): ?Node
    {
        $hasChanged = $this->stmtsManipulator->traverseStmtsAwareInScope($node, fn(Node $stmtsAware, array $parentNodes): bool => $this->refactorStmtsAware($stmtsAware, $parentNodes, $node));
        return $hasChanged ? $node : null;
    }
    /**
     * @param StmtsAware $node
     * @param Node[] $parentNodes
     * @param ClassMethod|Function_|Closure|FileNode $scopeNode
     */
    private function refactorStmtsAware(Node $node, array $parentNodes, Node $scopeNode): bool
    {
        if ($node->stmts === null) {
            return \false;
        }
        $hasChanged = \false;
        foreach ($node->stmts as $key => $stmt) {
            if (!$stmt instanceof Foreach_) {
                continue;
            }
            if (!$stmt->keyVar instanceof Variable) {
                continue;
            }
            $keyVar = $stmt->keyVar;
            $isNodeUsed = (bool) $this->nodeFinder->findFirst($stmt->stmts, fn(Node $node): bool => $this->exprUsedInNodeAnalyzer->isUsed($node, $keyVar));
            if ($isNodeUsed) {
                continue;
            }
            $keyVarName = (string) $this->getName($keyVar);
            if ($this->stmtsManipulator->isVariableUsedInNextStmt($node, $key + 1, $keyVarName, $parentNodes)) {
                continue;
            }
            if ($this->isBoundByReference($keyVar, $keyVarName, $scopeNode)) {
                continue;
            }
            $stmt->keyVar = null;
            $hasChanged = \true;
            // no @var tag to clean up
            if (strpos((string) $stmt->getDocComment(), '@var') === \false) {
                continue;
            }
            $phpDocInfo = $this->phpDocInfoFactory->createFromNode($stmt);
            if (!$phpDocInfo instanceof PhpDocInfo) {
                continue;
            }
            $varTagValues = $phpDocInfo->getPhpDocNode()->getVarTagValues();
            foreach ($varTagValues as $varTagValue) {
                $variableName = $varTagValue->variableName;
                if ($varTagValue->variableName === '$' . $keyVarName) {
                    $phpDocInfo->removeByType(VarTagValueNode::class, $variableName);
                    $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($stmt);
                }
            }
        }
        return $hasChanged;
    }
    /**
     * The loop writes the value another place reads, e.g. $statement->bindParam(':id', $id)
     *
     * @param ClassMethod|Function_|Closure|FileNode $scopeNode
     */
    private function isBoundByReference(Variable $keyVar, string $keyVarName, Node $scopeNode): bool
    {
        if ($this->variableAnalyzer->isStaticOrGlobal($keyVar) || $this->variableAnalyzer->isUsedByReference($keyVar)) {
            return \true;
        }
        return $this->nodeFinder->findFirst((array) $scopeNode->stmts, fn(Node $node): bool => $node instanceof CallLike && $this->isPassedByReference($node, $keyVarName)) instanceof Node;
    }
    private function isPassedByReference(CallLike $callLike, string $variableName): bool
    {
        if ($callLike->isPartialFunctionApplication()) {
            return \false;
        }
        foreach ($callLike->getArgs() as $position => $arg) {
            if (!$arg->value instanceof Variable || !$this->isName($arg->value, $variableName)) {
                continue;
            }
            $functionLikeReflection = $this->reflectionResolver->resolveFunctionLikeReflectionFromCall($callLike);
            if ($functionLikeReflection === null) {
                return \false;
            }
            $parameterReflections = ParametersAcceptorSelector::combineAcceptors($functionLikeReflection->getVariants())->getParameters();
            foreach ($parameterReflections as $parameterPosition => $parameterReflection) {
                $isSameParameter = $arg->name instanceof Identifier ? $parameterReflection->getName() === $arg->name->toString() : $parameterPosition === $position;
                if ($isSameParameter && $parameterReflection->passedByReference()->yes()) {
                    return \true;
                }
            }
        }
        return \false;
    }
}
