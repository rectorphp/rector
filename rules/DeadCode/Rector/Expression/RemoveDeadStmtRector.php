<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Expression;

use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Expr\Cast\Void_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Nop;
use PhpParser\NodeVisitor;
use PHPStan\Reflection\Php\PhpPropertyReflection;
use Rector\DeadCode\NodeAnalyzer\NoDiscardCallAnalyzer;
use Rector\DeadCode\NodeManipulator\LivingCodeManipulator;
use Rector\NodeAnalyzer\PropertyFetchAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\Expression\RemoveDeadStmtRector\RemoveDeadStmtRectorTest
 */
final class RemoveDeadStmtRector extends AbstractRector
{
    /**
     * @readonly
     */
    private LivingCodeManipulator $livingCodeManipulator;
    /**
     * @readonly
     */
    private NoDiscardCallAnalyzer $noDiscardCallAnalyzer;
    /**
     * @readonly
     */
    private PropertyFetchAnalyzer $propertyFetchAnalyzer;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    public function __construct(LivingCodeManipulator $livingCodeManipulator, NoDiscardCallAnalyzer $noDiscardCallAnalyzer, PropertyFetchAnalyzer $propertyFetchAnalyzer, ReflectionResolver $reflectionResolver)
    {
        $this->livingCodeManipulator = $livingCodeManipulator;
        $this->noDiscardCallAnalyzer = $noDiscardCallAnalyzer;
        $this->propertyFetchAnalyzer = $propertyFetchAnalyzer;
        $this->reflectionResolver = $reflectionResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove dead code statements', [new CodeSample(<<<'CODE_SAMPLE'
$value = 5;
$value;
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$value = 5;
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class];
    }
    /**
     * @param Expression $node
     * @return Node[]|Node|null|NodeVisitor::REMOVE_NODE
     */
    public function refactor(Node $node)
    {
        if ($this->hasPropertyReadSideEffect($node)) {
            return null;
        }
        if ($this->isVoidCastNoDiscardCall($node)) {
            return null;
        }
        $livingCode = $this->livingCodeManipulator->keepLivingCodeFromExpr($node->expr);
        if ($livingCode === []) {
            return $this->removeNodeAndKeepComments($node);
        }
        if ($livingCode === [$node->expr]) {
            return null;
        }
        $newNode = clone $node;
        $newNode->expr = array_shift($livingCode);
        $newNodes = [$newNode];
        foreach ($livingCode as $singleLivingCode) {
            $newNodes[] = new Expression($singleLivingCode);
        }
        return $newNodes;
    }
    private function hasPropertyReadSideEffect(Expression $expression): bool
    {
        if (!$this->propertyFetchAnalyzer->isPropertyFetch($expression->expr)) {
            return \false;
        }
        $propertyFetch = $expression->expr;
        $phpPropertyReflection = $this->reflectionResolver->resolvePropertyReflectionFromPropertyFetch($propertyFetch);
        /**
         *  property not found assume has class has __get method
         *  that can call non-defined property, that can have some special handling, eg: throw on special case
         */
        if (!$phpPropertyReflection instanceof PhpPropertyReflection) {
            return \true;
        }
        // a typed property without a default value can be uninitialized, then reading it throws an Error
        if ($this->isMaybeUninitialized($phpPropertyReflection)) {
            return \true;
        }
        if (!$propertyFetch instanceof PropertyFetch) {
            return \false;
        }
        // the declared property can be unset, then reading it calls __get(), e.g. to initialize it
        if ($phpPropertyReflection->hasHook('get')) {
            return \true;
        }
        // keep on maybe, e.g. a union where one of the classes has __get()
        return !$this->getType($propertyFetch->var)->hasMethod('__get')->no();
    }
    private function isMaybeUninitialized(PhpPropertyReflection $phpPropertyReflection): bool
    {
        if ($phpPropertyReflection->isPromoted()) {
            return \false;
        }
        // an untyped property defaults to null
        return !$phpPropertyReflection->getNativeReflection()->hasDefaultValue();
    }
    private function isVoidCastNoDiscardCall(Expression $expression): bool
    {
        if (!$expression->expr instanceof Void_) {
            return \false;
        }
        return $this->noDiscardCallAnalyzer->isNoDiscardCall($expression->expr->expr);
    }
    /**
     * @return NodeVisitor::REMOVE_NODE|Node
     */
    private function removeNodeAndKeepComments(Expression $expression)
    {
        if ($expression->getDocComment() instanceof Doc) {
            $nop = new Nop();
            $nop->setDocComment($expression->getDocComment());
            return $nop;
        }
        return NodeVisitor::REMOVE_NODE;
    }
}
