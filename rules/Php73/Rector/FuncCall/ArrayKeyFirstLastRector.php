<?php

declare (strict_types=1);
namespace Rector\Php73\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Reflection\ReflectionProvider;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\ValueObject\PolyfillPackage;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use Rector\VersionBonding\Contract\RelatedPolyfillInterface;
/**
 * This needs to removed 1 floor above, because only nodes in arrays can be removed why traversing,
 * see https://github.com/nikic/PHP-Parser/issues/389
 *
 * @see \Rector\Tests\Php73\Rector\FuncCall\ArrayKeyFirstLastRector\ArrayKeyFirstLastRectorTest
 */
final class ArrayKeyFirstLastRector extends AbstractRector implements MinPhpVersionInterface, RelatedPolyfillInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var string
     */
    private const ARRAY_KEY_FIRST = 'array_key_first';
    /**
     * @var string
     */
    private const ARRAY_KEY_LAST = 'array_key_last';
    /**
     * @var array<string, string>
     */
    private const PREVIOUS_TO_NEW_FUNCTIONS = ['reset' => self::ARRAY_KEY_FIRST, 'end' => self::ARRAY_KEY_LAST];
    public function __construct(ReflectionProvider $reflectionProvider, BetterNodeFinder $betterNodeFinder)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Make use of array_key_first() and array_key_last()', [new CodeSample(<<<'CODE_SAMPLE'
reset($items);
$firstKey = key($items);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$firstKey = array_key_first($items);
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
end($items);
$lastKey = key($items);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$lastKey = array_key_last($items);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return NodeGroup::STMTS_AWARE;
    }
    /**
     * @param StmtsAware $node
     * @return ?StmtsAware
     */
    public function refactor(Node $node): ?Node
    {
        return $this->processArrayKeyFirstLast($node);
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_73;
    }
    public function providePolyfillPackage(): string
    {
        return PolyfillPackage::PHP_73;
    }
    /**
     * @param StmtsAware $stmtsAware
     * @return StmtsAware|null
     */
    private function processArrayKeyFirstLast(Node $stmtsAware, int $jumpToKey = 0): ?Node
    {
        if ($stmtsAware->stmts === null) {
            return null;
        }
        /** @var int $totalKeys */
        $totalKeys = array_key_last($stmtsAware->stmts);
        for ($key = $jumpToKey; $key < $totalKeys; ++$key) {
            if (!isset($stmtsAware->stmts[$key], $stmtsAware->stmts[$key + 1])) {
                break;
            }
            if (!$stmtsAware->stmts[$key] instanceof Expression) {
                continue;
            }
            $stmt = $stmtsAware->stmts[$key];
            if ($this->shouldSkip($stmt)) {
                continue;
            }
            $nextStmt = $stmtsAware->stmts[$key + 1];
            /** @var FuncCall $resetOrEndFuncCall */
            $resetOrEndFuncCall = $stmt->expr;
            $keyFuncCall = $this->resolveKeyFuncCall($nextStmt, $resetOrEndFuncCall);
            if (!$keyFuncCall instanceof FuncCall) {
                continue;
            }
            if ($this->hasInternalPointerUsedNext($stmtsAware, $key + 1, $totalKeys, $keyFuncCall)) {
                continue;
            }
            if (!isset(self::PREVIOUS_TO_NEW_FUNCTIONS[$this->getName($stmt->expr)])) {
                continue;
            }
            $newName = self::PREVIOUS_TO_NEW_FUNCTIONS[$this->getName($stmt->expr)];
            $keyFuncCall->name = new Name($newName);
            $this->changeNextKeyCall($stmtsAware, $key + 2, $resetOrEndFuncCall, $keyFuncCall->name);
            unset($stmtsAware->stmts[$key]);
            return $stmtsAware;
        }
        return null;
    }
    /**
     * @param StmtsAware $stmtsAware
     */
    private function changeNextKeyCall(Node $stmtsAware, int $key, FuncCall $resetOrEndFuncCall, Name $newName): void
    {
        if ($stmtsAware->stmts === null) {
            return;
        }
        $counter = count($stmtsAware->stmts);
        for ($nextKey = $key; $nextKey < $counter; ++$nextKey) {
            if (!isset($stmtsAware->stmts[$nextKey])) {
                break;
            }
            if ($stmtsAware->stmts[$nextKey] instanceof Expression && !$this->shouldSkip($stmtsAware->stmts[$nextKey])) {
                $this->processArrayKeyFirstLast($stmtsAware, $nextKey);
                break;
            }
            $keyFuncCall = $this->resolveKeyFuncCall($stmtsAware->stmts[$nextKey], $resetOrEndFuncCall);
            if (!$keyFuncCall instanceof FuncCall) {
                continue;
            }
            $keyFuncCall->name = $newName;
        }
    }
    private function resolveKeyFuncCall(Stmt $nextStmt, FuncCall $resetOrEndFuncCall): ?FuncCall
    {
        if ($resetOrEndFuncCall->isPartialFunctionApplication()) {
            return null;
        }
        /** @var FuncCall|null */
        return $this->betterNodeFinder->findFirst($nextStmt, function (Node $subNode) use ($resetOrEndFuncCall): bool {
            if (!$subNode instanceof FuncCall) {
                return \false;
            }
            if (!$this->isName($subNode, 'key')) {
                return \false;
            }
            if ($subNode->isPartialFunctionApplication()) {
                return \false;
            }
            $resetOrEndArg = $resetOrEndFuncCall->getArg('array', 0);
            $keyArg = $subNode->getArg('array', 0);
            if (!$resetOrEndArg instanceof Arg || !$keyArg instanceof Arg) {
                return \false;
            }
            return $this->nodeComparator->areNodesEqual($resetOrEndArg, $keyArg);
        });
    }
    /**
     * @param StmtsAware $stmtsAware
     */
    private function hasInternalPointerUsedNext(Node $stmtsAware, int $nextKey, int $totalKeys, FuncCall $funcCall): bool
    {
        for ($key = $nextKey; $key <= $totalKeys; ++$key) {
            if (!isset($stmtsAware->stmts[$key])) {
                continue;
            }
            // pointer is moved again, later calls do not depend on the removed one
            if ($this->isPointerResetOrEnd($stmtsAware->stmts[$key], $funcCall)) {
                return \false;
            }
            $hasPointerCallNext = (bool) $this->betterNodeFinder->findFirst($stmtsAware->stmts[$key], function (Node $subNode) use ($funcCall): bool {
                if (!$subNode instanceof FuncCall) {
                    return \false;
                }
                if (!$this->isNames($subNode, ['prev', 'next', 'current', 'pos'])) {
                    return \false;
                }
                if ($subNode->isPartialFunctionApplication()) {
                    return \true;
                }
                $subNodeArg = $subNode->getArg('array', 0);
                $funcCallArg = $funcCall->getArg('array', 0);
                if (!$subNodeArg instanceof Arg || !$funcCallArg instanceof Arg) {
                    return \true;
                }
                return $this->nodeComparator->areNodesEqual($subNodeArg->value, $funcCallArg->value);
            });
            if ($hasPointerCallNext) {
                return \true;
            }
        }
        return \false;
    }
    private function isPointerResetOrEnd(Stmt $stmt, FuncCall $funcCall): bool
    {
        if (!$stmt instanceof Expression || !$stmt->expr instanceof FuncCall) {
            return \false;
        }
        if (!$this->isNames($stmt->expr, ['reset', 'end'])) {
            return \false;
        }
        if ($stmt->expr->isPartialFunctionApplication()) {
            return \false;
        }
        $stmtArg = $stmt->expr->getArg('array', 0);
        $funcCallArg = $funcCall->getArg('array', 0);
        if (!$stmtArg instanceof Arg || !$funcCallArg instanceof Arg) {
            return \false;
        }
        return $this->nodeComparator->areNodesEqual($stmtArg->value, $funcCallArg->value);
    }
    private function shouldSkip(Expression $expression): bool
    {
        if (!$expression->expr instanceof FuncCall) {
            return \true;
        }
        if (!$this->isNames($expression->expr, ['reset', 'end'])) {
            return \true;
        }
        if (!$this->reflectionProvider->hasFunction(new Name(self::ARRAY_KEY_FIRST), null)) {
            return \true;
        }
        return !$this->reflectionProvider->hasFunction(new Name(self::ARRAY_KEY_LAST), null);
    }
}
