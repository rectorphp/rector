<?php

declare (strict_types=1);
namespace Rector\Php53\Rector\Ternary;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Ternary;
use Rector\DeadCode\SideEffect\PureFunctionDetector;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php53\Rector\Ternary\TernaryToElvisRector\TernaryToElvisRectorTest
 */
final class TernaryToElvisRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private PureFunctionDetector $pureFunctionDetector;
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    public function __construct(BetterNodeFinder $betterNodeFinder, PureFunctionDetector $pureFunctionDetector, SideEffectNodeDetector $sideEffectNodeDetector)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->pureFunctionDetector = $pureFunctionDetector;
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use `?:` instead of `?`, where useful', [new CodeSample(<<<'CODE_SAMPLE'
function elvis()
{
    $value = $a ? $a : false;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
function elvis()
{
    $value = $a ?: false;
}
CODE_SAMPLE
)]);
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
        if (!$this->nodeComparator->areNodesEqual($node->cond, $node->if)) {
            return null;
        }
        // evaluated twice in ternary, but only once in "?:", e.g. $items[$i++] or array_pop($items)
        if ($this->hasSideEffect($node->cond)) {
            return null;
        }
        $node->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        /** @var Expr $nodeIf */
        $nodeIf = $node->if;
        if ($node->else instanceof Ternary && $this->isParenthesized($nodeIf, $node->else)) {
            $node->else->setAttribute(AttributeKey::WRAPPED_IN_PARENTHESES, \true);
        }
        $node->if = null;
        return $node;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_53;
    }
    private function hasSideEffect(Expr $expr): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($expr, function (Node $node): bool {
            if ($node instanceof FuncCall) {
                return !$this->pureFunctionDetector->detect($node);
            }
            return $this->sideEffectNodeDetector->isVariableChange($node);
        });
    }
    private function isParenthesized(Expr $ifExpr, Expr $elseExpr): bool
    {
        $tokens = $this->getFile()->getOldTokens();
        $ifExprTokenEnd = $ifExpr->getEndTokenPos();
        $elseExprTokenStart = $elseExpr->getStartTokenPos();
        if ($ifExprTokenEnd < 0 || $elseExprTokenStart < 0 || $elseExprTokenStart <= $ifExprTokenEnd) {
            return \false;
        }
        while (isset($tokens[$ifExprTokenEnd])) {
            ++$ifExprTokenEnd;
            if ($elseExprTokenStart === $ifExprTokenEnd) {
                break;
            }
            if ((string) $tokens[$ifExprTokenEnd] === '(') {
                return \true;
            }
        }
        return \false;
    }
}
