<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit90\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * at($index) matches the call at that position among all calls on the mock, so all at() expectations of one mock
 * are rewritten together, or not at all.
 *
 * @see \Rector\PHPUnit\Tests\PHPUnit90\Rector\MethodCall\ReplaceAtMethodWithDesiredMatcherRector\ReplaceAtMethodWithDesiredMatcherRectorTest
 */
final class ReplaceAtMethodWithDesiredMatcherRector extends AbstractRector
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace at() method calls of one mock with a single matcher, when they expect consecutive calls of the same method', [new CodeSample(<<<'CODE_SAMPLE'
$mock->expects($this->at(0))
    ->method('foo')
    ->with(1)
    ->willReturn('a');

$mock->expects($this->at(1))
    ->method('foo')
    ->with(2)
    ->willReturn('b');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$mock->expects($this->exactly(2))->method('foo')->withConsecutive([1], [2])->willReturnOnConsecutiveCalls('a', 'b');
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
    public function refactor(Node $node): ?ClassMethod
    {
        if ($node->stmts === null || !$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        /** @var array<string, array<int, Expression>> $expectationsByMock */
        $expectationsByMock = [];
        // a stubbed method call shifts the at() indexes too
        $stubbedMocks = [];
        foreach ($node->stmts as $key => $stmt) {
            if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
                continue;
            }
            $expectsMethodCall = $this->findChainCall($stmt->expr, 'expects');
            if ($expectsMethodCall instanceof MethodCall) {
                $mockName = $this->getName($expectsMethodCall->var);
                if (!$expectsMethodCall->var instanceof Variable || $mockName === null) {
                    continue;
                }
                $expectationsByMock[$mockName][$key] = $stmt;
                continue;
            }
            $methodMethodCall = $this->findChainCall($stmt->expr, 'method');
            if ($methodMethodCall instanceof MethodCall && $methodMethodCall->var instanceof Variable) {
                $stubbedMocks[(string) $this->getName($methodMethodCall->var)] = \true;
            }
        }
        $hasChanged = \false;
        foreach ($expectationsByMock as $mockName => $expectations) {
            if (isset($stubbedMocks[$mockName])) {
                continue;
            }
            $sequence = $this->resolveSequence($expectations);
            if ($sequence === null) {
                continue;
            }
            $firstKey = array_key_first($expectations);
            if ($firstKey === null) {
                continue;
            }
            if (count($sequence) === 1) {
                $this->replaceAtWithOnce($sequence[0]);
                $hasChanged = \true;
                continue;
            }
            $node->stmts[$firstKey] = new Expression($this->createConsecutiveExpectation($sequence));
            foreach (array_keys($expectations) as $key) {
                if ($key !== $firstKey) {
                    unset($node->stmts[$key]);
                }
            }
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        $node->stmts = array_values($node->stmts);
        return $node;
    }
    private function findChainCall(MethodCall $methodCall, string $name): ?MethodCall
    {
        $current = $methodCall;
        while ($current instanceof MethodCall) {
            if ($this->isName($current->name, $name)) {
                return $current;
            }
            $current = $current->var;
        }
        return null;
    }
    /**
     * Every expectation of the mock is at(), the indexes run 0..n-1 without a gap, all on the same method, with only
     * with() and willReturn() besides, and either all or none of them using each.
     *
     * @param array<int, Expression> $expectations
     * @return array<int, array{expects: MethodCall, method: String_, with: Arg[]|null, willReturn: Arg|null}>|null
     */
    private function resolveSequence(array $expectations): ?array
    {
        $sequence = [];
        foreach ($expectations as $expectation) {
            /** @var MethodCall $methodCall */
            $methodCall = $expectation->expr;
            $parts = $this->resolveParts($methodCall);
            if ($parts === null) {
                return null;
            }
            [$index, $part] = $parts;
            if (isset($sequence[$index])) {
                return null;
            }
            $sequence[$index] = $part;
        }
        ksort($sequence);
        if (array_keys($sequence) !== range(0, count($sequence) - 1)) {
            return null;
        }
        $methodName = $sequence[0]['method']->value;
        $withCount = 0;
        $willReturnCount = 0;
        foreach ($sequence as $part) {
            if (strtolower($part['method']->value) !== strtolower($methodName)) {
                return null;
            }
            $withCount += $part['with'] === null ? 0 : 1;
            $willReturnCount += $part['willReturn'] instanceof Arg ? 1 : 0;
        }
        if (!in_array($withCount, [0, count($sequence)], \true)) {
            return null;
        }
        if (!in_array($willReturnCount, [0, count($sequence)], \true)) {
            return null;
        }
        return $sequence;
    }
    /**
     * @return array{int, array{expects: MethodCall, method: String_, with: Arg[]|null, willReturn: Arg|null}}|null
     */
    private function resolveParts(MethodCall $methodCall): ?array
    {
        $method = null;
        $with = null;
        $willReturn = null;
        $current = $methodCall;
        while ($current instanceof MethodCall && !$this->isName($current->name, 'expects')) {
            if ($current->isPartialFunctionApplication()) {
                return null;
            }
            $args = $current->getArgs();
            if ($this->isName($current->name, 'method') && !$method instanceof String_ && count($args) === 1 && $args[0]->value instanceof String_) {
                $method = $args[0]->value;
            } elseif ($this->isName($current->name, 'with') && $with === null && $this->arePlainArgs($args)) {
                $with = $args;
            } elseif ($this->isName($current->name, 'willReturn') && !$willReturn instanceof Arg && count($args) === 1 && $this->arePlainArgs($args)) {
                $willReturn = $args[0];
            } else {
                return null;
            }
            $current = $current->var;
        }
        // a property mock may get more expectations in setUp() or another helper
        if (!$current instanceof MethodCall || !$current->var instanceof Variable || !$method instanceof String_ || $current->isPartialFunctionApplication()) {
            return null;
        }
        $expectsArgs = $current->getArgs();
        if (count($expectsArgs) !== 1) {
            return null;
        }
        $index = $this->resolveAtIndex($expectsArgs[0]->value);
        if ($index === null) {
            return null;
        }
        return [$index, ['expects' => $current, 'method' => $method, 'with' => $with, 'willReturn' => $willReturn]];
    }
    private function resolveAtIndex(Expr $expr): ?int
    {
        if ($expr instanceof MethodCall) {
            if (!$expr->var instanceof Variable || !$this->isName($expr->var, 'this')) {
                return null;
            }
        } elseif ($expr instanceof StaticCall) {
            if (!$this->isNames($expr->class, ['self', 'static'])) {
                return null;
            }
        } else {
            return null;
        }
        if (!$this->isName($expr->name, 'at') || $expr->isPartialFunctionApplication()) {
            return null;
        }
        $args = $expr->getArgs();
        if (count($args) !== 1 || !$args[0]->value instanceof Int_) {
            return null;
        }
        return $args[0]->value->value;
    }
    /**
     * @param Arg[] $args
     */
    private function arePlainArgs(array $args): bool
    {
        $found = \true;
        foreach ($args as $arg) {
            if (!(!$arg->unpack && !$arg->name instanceof Identifier)) {
                $found = \false;
                break;
            }
        }
        return $found;
    }
    /**
     * @param array{expects: MethodCall, method: String_, with: Arg[]|null, willReturn: Arg|null} $part
     */
    private function replaceAtWithOnce(array $part): void
    {
        $atCall = $part['expects']->getArgs()[0]->value;
        if ($atCall instanceof MethodCall) {
            $part['expects']->args[0] = new Arg(new MethodCall($atCall->var, 'once'));
            return;
        }
        /** @var StaticCall $atCall */
        $part['expects']->args[0] = new Arg(new StaticCall($atCall->class, 'once'));
    }
    /**
     * @param array<int, array{expects: MethodCall, method: String_, with: Arg[]|null, willReturn: Arg|null}> $sequence
     */
    private function createConsecutiveExpectation(array $sequence): MethodCall
    {
        $first = $sequence[0];
        /** @var MethodCall|StaticCall $atCall */
        $atCall = $first['expects']->getArgs()[0]->value;
        $countArgs = [new Arg(new Int_(count($sequence)))];
        $exactly = $atCall instanceof MethodCall ? new MethodCall($atCall->var, 'exactly', $countArgs) : new StaticCall($atCall->class, 'exactly', $countArgs);
        $methodCall = new MethodCall($first['expects']->var, 'expects', [new Arg($exactly)]);
        $methodCall = new MethodCall($methodCall, 'method', [new Arg($first['method'])]);
        if ($first['with'] !== null) {
            $consecutiveArgs = [];
            foreach ($sequence as $part) {
                $items = array_map(static fn(Arg $arg): ArrayItem => new ArrayItem($arg->value), (array) $part['with']);
                $consecutiveArgs[] = new Arg(new Array_($items));
            }
            $methodCall = new MethodCall($methodCall, 'withConsecutive', $consecutiveArgs);
        }
        if ($first['willReturn'] instanceof Arg) {
            $returnArgs = [];
            foreach ($sequence as $part) {
                /** @var Arg $willReturn */
                $willReturn = $part['willReturn'];
                $returnArgs[] = new Arg($willReturn->value);
            }
            $methodCall = new MethodCall($methodCall, 'willReturnOnConsecutiveCalls', $returnArgs);
        }
        return $methodCall;
    }
}
