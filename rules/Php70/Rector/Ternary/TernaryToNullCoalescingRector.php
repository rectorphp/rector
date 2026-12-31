<?php

declare (strict_types=1);
namespace Rector\Php70\Rector\Ternary;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\Application\File;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php70\Rector\Ternary\TernaryToNullCoalescingRector\TernaryToNullCoalescingRectorTest
 */
final class TernaryToNullCoalescingRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * Change the value on each run, the ternary runs them twice and ?? only once
     *
     * @var array<class-string<Node>>
     */
    private const REPEATED_CHANGE_NODE_TYPES = [AssignOp::class, PreInc::class, PostInc::class, PreDec::class, PostDec::class];
    public function __construct(ValueResolver $valueResolver, BetterNodeFinder $betterNodeFinder)
    {
        $this->valueResolver = $valueResolver;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes unneeded null check to ?? operator', [new CodeSample('$value === null ? 10 : $value;', '$value ?? 10;'), new CodeSample('isset($value) ? $value : 10;', '$value ?? 10;'), new CodeSample('is_null($value) ? 10 : $value;', '$value ?? 10;')]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Ternary::class];
    }
    /**
     * @param Ternary $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->cond instanceof Isset_) {
            return $this->processTernaryWithIsset($node, $node->cond);
        }
        if ($node->cond instanceof FuncCall && $this->isName($node->cond, 'is_null')) {
            return $this->processTernaryWithIsNull($node, $node->cond, \false);
        }
        if ($node->cond instanceof BooleanNot && $node->cond->expr instanceof FuncCall && $this->isName($node->cond->expr, 'is_null')) {
            return $this->processTernaryWithIsNull($node, $node->cond->expr, \true);
        }
        if ($node->cond instanceof Identical) {
            $checkedNode = $node->else;
            $fallbackNode = $node->if;
        } elseif ($node->cond instanceof NotIdentical) {
            $checkedNode = $node->if;
            $fallbackNode = $node->else;
        } else {
            // not a match
            return null;
        }
        if (!$checkedNode instanceof Expr) {
            return null;
        }
        if (!$fallbackNode instanceof Expr) {
            return null;
        }
        $ternaryCompareNode = $node->cond;
        if ($this->isNullMatch($ternaryCompareNode->left, $ternaryCompareNode->right, $checkedNode)) {
            $this->preserveWrappedFallback($fallbackNode);
            return $this->createCoalesce($checkedNode, $fallbackNode);
        }
        if ($this->isNullMatch($ternaryCompareNode->right, $ternaryCompareNode->left, $checkedNode)) {
            $this->preserveWrappedFallback($fallbackNode);
            return $this->createCoalesce($checkedNode, $fallbackNode);
        }
        return null;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_70;
    }
    private function processTernaryWithIsNull(Ternary $ternary, FuncCall $isNullFuncCall, bool $isNegated): ?Coalesce
    {
        if (count($isNullFuncCall->args) !== 1) {
            return null;
        }
        $firstArg = $isNullFuncCall->args[0];
        if (!$firstArg instanceof Arg) {
            return null;
        }
        $checkedExpr = $firstArg->value;
        if ($isNegated) {
            if (!$ternary->if instanceof Expr) {
                return null;
            }
            if (!$this->nodeComparator->areNodesEqual($ternary->if, $checkedExpr)) {
                return null;
            }
            $this->preserveWrappedFallback($ternary->else);
            return $this->createCoalesce($ternary->if, $ternary->else);
        }
        if (!$this->nodeComparator->areNodesEqual($ternary->else, $checkedExpr)) {
            return null;
        }
        if (!$ternary->if instanceof Expr) {
            return null;
        }
        $this->preserveWrappedFallback($ternary->if);
        return $this->createCoalesce($ternary->else, $ternary->if);
    }
    private function processTernaryWithIsset(Ternary $ternary, Isset_ $isset): ?Coalesce
    {
        if (!$ternary->if instanceof Expr) {
            return null;
        }
        if ($isset->vars === []) {
            return null;
        }
        // none or multiple isset values cannot be handled here
        if (count($isset->vars) > 1) {
            return null;
        }
        // isset($this) is false in a closure called without an object, where $this ?? ... throws an Error
        if ($ternary->if instanceof Variable && $this->isName($ternary->if, 'this')) {
            return null;
        }
        if (!$this->nodeComparator->areNodesEqual($ternary->if, $isset->vars[0])) {
            return null;
        }
        // a nested coalescable ternary fallback is converted in the same pass; chained ?? needs no parentheses
        if ($ternary->else instanceof Ternary) {
            $convertedElse = $this->refactor($ternary->else);
            if ($convertedElse instanceof Expr) {
                return $this->createCoalesce($ternary->if, $convertedElse);
            }
        }
        if (($ternary->else instanceof Ternary || $ternary->else instanceof BinaryOp) && $this->isTernaryParenthesized($this->getFile(), $ternary->cond, $ternary)) {
            $ternary->else->setAttribute(AttributeKey::WRAPPED_IN_PARENTHESES, \true);
        }
        return $this->createCoalesce($ternary->if, $ternary->else);
    }
    private function isTernaryParenthesized(File $file, Expr $expr, Ternary $ternary): bool
    {
        $oldTokens = $file->getOldTokens();
        $endTokenPost = $ternary->getEndTokenPos();
        if (isset($oldTokens[$endTokenPost]) && (string) $oldTokens[$endTokenPost] === ')') {
            $startTokenPos = $ternary->else->getStartTokenPos();
            $previousEndTokenPost = $expr->getEndTokenPos();
            while ($startTokenPos > $previousEndTokenPost) {
                --$startTokenPos;
                if (!isset($oldTokens[$startTokenPos])) {
                    return \false;
                }
                // handle space before open parentheses
                if (trim((string) $oldTokens[$startTokenPos]) === '') {
                    continue;
                }
                return (string) $oldTokens[$startTokenPos] === '(';
            }
            return \false;
        }
        return \false;
    }
    private function isNullMatch(Expr $possibleNullExpr, Expr $firstNode, Expr $secondNode): bool
    {
        if (!$this->valueResolver->isNull($possibleNullExpr)) {
            return \false;
        }
        return $this->nodeComparator->areNodesEqual($firstNode, $secondNode);
    }
    private function createCoalesce(Expr $checkedExpr, Expr $fallbackExpr): ?Coalesce
    {
        if ($this->betterNodeFinder->hasInstancesOf($checkedExpr, self::REPEATED_CHANGE_NODE_TYPES)) {
            return null;
        }
        if ($this->isExprParenthesized($this->getFile(), $checkedExpr)) {
            $checkedExpr->setAttribute(AttributeKey::WRAPPED_IN_PARENTHESES, \true);
        }
        return new Coalesce($checkedExpr, $fallbackExpr);
    }
    private function preserveWrappedFallback(Expr $expr): void
    {
        if (!$expr instanceof BinaryOp && !$expr instanceof Ternary) {
            return;
        }
        if (!$this->isExprParenthesized($this->getFile(), $expr)) {
            return;
        }
        $expr->setAttribute(AttributeKey::WRAPPED_IN_PARENTHESES, \true);
    }
    private function isExprParenthesized(File $file, Expr $expr): bool
    {
        $oldTokens = $file->getOldTokens();
        $startTokenPos = $expr->getStartTokenPos();
        $endTokenPos = $expr->getEndTokenPos();
        while (isset($oldTokens[$startTokenPos - 1]) && trim((string) $oldTokens[$startTokenPos - 1]) === '') {
            --$startTokenPos;
        }
        while (isset($oldTokens[$endTokenPos + 1]) && trim((string) $oldTokens[$endTokenPos + 1]) === '') {
            ++$endTokenPos;
        }
        return isset($oldTokens[$startTokenPos - 1], $oldTokens[$endTokenPos + 1]) && (string) $oldTokens[$startTokenPos - 1] === '(' && (string) $oldTokens[$endTokenPos + 1] === ')';
    }
}
