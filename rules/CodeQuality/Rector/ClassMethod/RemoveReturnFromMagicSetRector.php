<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitor;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\MethodName;
/**
 * @see \Rector\Tests\CodeQuality\Rector\ClassMethod\RemoveReturnFromMagicSetRector\RemoveReturnFromMagicSetRectorTest
 */
final class RemoveReturnFromMagicSetRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
    /**
     * @readonly
     */
    private DocBlockUpdater $docBlockUpdater;
    public function __construct(ExprAnalyzer $exprAnalyzer, PhpDocInfoFactory $phpDocInfoFactory, DocBlockUpdater $docBlockUpdater)
    {
        $this->exprAnalyzer = $exprAnalyzer;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->docBlockUpdater = $docBlockUpdater;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove returned value and @return tag from __set() magic method, as PHP ignores its return value', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    /**
     * @return $this
     */
    public function __set(string $name, mixed $value)
    {
        return $this->addField($name, $value);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function __set(string $name, mixed $value)
    {
        $this->addField($name, $value);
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
        return [ClassMethod::class];
    }
    /**
     * @param ClassMethod $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->stmts === null || $node->stmts === []) {
            return null;
        }
        if (!$this->isName($node, MethodName::__SET)) {
            return null;
        }
        $lastStmt = $node->stmts[array_key_last($node->stmts)];
        $isLastStmtReturnedExpr = $lastStmt instanceof Return_ && $lastStmt->expr instanceof Expr;
        if (!$this->removeReturnedExprs($node)) {
            return null;
        }
        if ($isLastStmtReturnedExpr) {
            $this->removeLastEmptyReturn($node);
        }
        $this->removeReturnTag($node);
        return $node;
    }
    private function removeReturnedExprs(ClassMethod $classMethod): bool
    {
        $hasChanged = \false;
        $this->traverseNodesWithCallable($classMethod, function (Node $subNode) use (&$hasChanged) {
            if ($subNode instanceof Class_ || $subNode instanceof Function_ || $subNode instanceof Closure) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (!$subNode instanceof Return_ || !$subNode->expr instanceof Expr) {
                return null;
            }
            $hasChanged = \true;
            if (!$subNode->expr instanceof Variable && $this->exprAnalyzer->isDynamicExpr($subNode->expr)) {
                $expression = new Expression($subNode->expr);
                $this->mirrorComments($expression, $subNode);
                return [$expression, new Return_()];
            }
            $subNode->expr = null;
            return $subNode;
        });
        return $hasChanged;
    }
    private function removeLastEmptyReturn(ClassMethod $classMethod): void
    {
        $stmts = (array) $classMethod->stmts;
        $lastStmt = array_pop($stmts);
        // keep return with comments, to avoid losing them
        if (!$lastStmt instanceof Return_ || $lastStmt->getComments() !== []) {
            return;
        }
        $classMethod->stmts = $stmts;
    }
    private function removeReturnTag(ClassMethod $classMethod): void
    {
        $phpDocInfo = $this->phpDocInfoFactory->createFromNode($classMethod);
        if ((($nullsafeVariable1 = $phpDocInfo) ? $nullsafeVariable1->removeByType(ReturnTagValueNode::class) : null) !== \true) {
            return;
        }
        $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($classMethod);
    }
}
