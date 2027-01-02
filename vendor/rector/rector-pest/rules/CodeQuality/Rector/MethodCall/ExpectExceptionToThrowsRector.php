<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use Rector\Pest\NodeAnalyzer\TestCallAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\MethodCall\ExpectExceptionToThrowsRector\ExpectExceptionToThrowsRectorTest
 */
final class ExpectExceptionToThrowsRector extends AbstractRector
{
    /**
     * @readonly
     */
    private TestCallAnalyzer $testCallAnalyzer;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(TestCallAnalyzer $testCallAnalyzer, ReflectionProvider $reflectionProvider)
    {
        $this->testCallAnalyzer = $testCallAnalyzer;
        $this->reflectionProvider = $reflectionProvider;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expectException() and expectExceptionMessage() on a test call to throws()', [new CodeSample(<<<'CODE_SAMPLE'
it('throws', function () {
    throw new RuntimeException('Not supported');
})->expectException(RuntimeException::class)->expectExceptionMessage('Not supported');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
it('throws', function () {
    throw new RuntimeException('Not supported');
})->throws(RuntimeException::class, 'Not supported');
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        $exceptionArg = $this->matchOnlyArg($node, 'expectException');
        $messageArg = $this->matchOnlyArg($node, 'expectExceptionMessage');
        if (!$exceptionArg instanceof Arg && !$messageArg instanceof Arg) {
            return null;
        }
        if (!$this->testCallAnalyzer->isRootedInTestFuncCallWithClosure($node->var)) {
            return null;
        }
        // both calls next to each other make a single throws()
        $previousExceptionArg = $this->matchOnlyArg($node->var, 'expectException');
        $previousMessageArg = $this->matchOnlyArg($node->var, 'expectExceptionMessage');
        $mergedExceptionArg = $exceptionArg ?? $previousExceptionArg;
        $mergedMessageArg = $messageArg ?? $previousMessageArg;
        if ($node->var instanceof MethodCall && $mergedExceptionArg instanceof Arg && $mergedMessageArg instanceof Arg && $this->isExistingClass($mergedExceptionArg->value)) {
            $throwsMethodCall = $node->var;
            $throwsMethodCall->name = new Identifier('throws');
            $throwsMethodCall->args = [$mergedExceptionArg, $mergedMessageArg];
            return $throwsMethodCall;
        }
        if ($exceptionArg instanceof Arg && !$this->isExistingClass($exceptionArg->value)) {
            return null;
        }
        if ($messageArg instanceof Arg && !$this->isMessage($messageArg->value)) {
            return null;
        }
        $node->name = new Identifier('throws');
        return $node;
    }
    private function matchOnlyArg(Expr $expr, string $methodName): ?Arg
    {
        if (!$expr instanceof MethodCall || !$this->isName($expr->name, $methodName)) {
            return null;
        }
        if ($expr->isFirstClassCallable()) {
            return null;
        }
        $args = $expr->getArgs();
        if (count($args) !== 1 || $args[0]->unpack || $args[0]->name instanceof Identifier) {
            return null;
        }
        return $args[0];
    }
    /**
     * throws() takes an interface or a missing class for a message
     */
    private function isExistingClass(Expr $expr): bool
    {
        if (!$expr instanceof ClassConstFetch || !$expr->class instanceof Name || !$this->isName($expr->name, 'class')) {
            return \false;
        }
        $className = $this->getName($expr->class);
        if (!$this->reflectionProvider->hasClass($className)) {
            return \false;
        }
        return $this->reflectionProvider->getClass($className)->isClass();
    }
    /**
     * throws() takes a message that is also a class name for the class
     */
    private function isMessage(Expr $expr): bool
    {
        return $expr instanceof String_ && preg_match('#[^\w\\\\\\x80-\xff]#', $expr->value) === 1;
    }
}
