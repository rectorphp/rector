<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PHPUnit\CodeQuality\NodeAnalyser\LaterAssertInstanceOfFinder;
use Rector\PHPUnit\CodeQuality\ValueObject\VariableNameToType;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\PHPUnit\Tests\CodeQuality\Rector\MethodCall\AssertEmptyNullableObjectToAssertInstanceofRector\AssertEmptyNullableObjectToAssertInstanceofRectorTest
 */
final class AssertEmptyNullableObjectToAssertInstanceofRector extends AbstractRector
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @readonly
     */
    private LaterAssertInstanceOfFinder $laterAssertInstanceOfFinder;
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer, LaterAssertInstanceOfFinder $laterAssertInstanceOfFinder)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->laterAssertInstanceOfFinder = $laterAssertInstanceOfFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change assertNotEmpty() and assertNotNull() on an object to more clear assertInstanceof()', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

class SomeClass extends TestCase
{
    public function test()
    {
        $someObject = new stdClass();

        $this->assertNotEmpty($someObject);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

class SomeClass extends TestCase
{
    public function test()
    {
        $someObject = new stdClass();

        $this->assertInstanceof(stdClass::class, $someObject);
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
        return NodeGroup::STMTS_AWARE;
    }
    /**
     * @param StmtsAware $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->stmts === null || !$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        $hasChanged = \false;
        foreach ($node->stmts as $key => $stmt) {
            if (!$stmt instanceof Expression) {
                continue;
            }
            $methodCall = $stmt->expr;
            if (!$this->testsNodeAnalyzer->isMethodCallOrTestCaseStaticCall($methodCall)) {
                continue;
            }
            $className = $this->matchNullableObjectClassName($methodCall);
            if ($className === null) {
                continue;
            }
            $nextStmt = $node->stmts[$key + 1] ?? null;
            if ($nextStmt instanceof Expression && $this->isSameAssertInstanceOf($nextStmt, $methodCall, $className)) {
                // keep the custom message and comments
                if (count($methodCall->getArgs()) > 1 || $stmt->getComments() !== [] || $nextStmt->getComments() !== []) {
                    continue;
                }
                // move the next assert here, to keep the blank line above
                $stmt->expr = $nextStmt->expr;
                unset($node->stmts[$key + 1]);
                $hasChanged = \true;
                continue;
            }
            $this->refactorToAssertInstanceOf($methodCall, $className);
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        $node->stmts = array_values($node->stmts);
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $methodCall
     */
    private function matchNullableObjectClassName($methodCall): ?string
    {
        if (!$this->isNames($methodCall->name, ['assertNotEmpty', 'assertNotNull'])) {
            return null;
        }
        if ($methodCall->isPartialFunctionApplication()) {
            return null;
        }
        $firstArg = $methodCall->getArgs()[0] ?? null;
        if (!$firstArg instanceof Arg) {
            return null;
        }
        $firstArgType = $this->getType($firstArg->value);
        if (!$firstArgType instanceof UnionType) {
            return null;
        }
        $pureType = TypeCombinator::removeNull($firstArgType);
        if (!$pureType instanceof ObjectType) {
            return null;
        }
        // assertNotEmpty() counts the items of a Countable, assertInstanceOf() would allow an empty one
        if ($this->isName($methodCall->name, 'assertNotEmpty') && (new ObjectType('Countable'))->isSuperTypeOf($pureType)->yes()) {
            return null;
        }
        // anonymous class has no writable class name, PHPStan uses an internal AnonymousClass<hash> name
        if ($pureType->getClassReflection() instanceof ClassReflection && $pureType->getClassReflection()->isAnonymous()) {
            return null;
        }
        return $pureType->getClassName();
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $methodCall
     */
    private function isSameAssertInstanceOf(Expression $nextStmt, $methodCall, string $className): bool
    {
        $assertedExpr = $methodCall->getArgs()[0]->value;
        if (!$assertedExpr instanceof Variable) {
            return \false;
        }
        $variableName = $this->getName($assertedExpr);
        if ($variableName === null) {
            return \false;
        }
        return $this->laterAssertInstanceOfFinder->find([$nextStmt], 0, new VariableNameToType($variableName, $className)) instanceof Expression;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $methodCall
     */
    private function refactorToAssertInstanceOf($methodCall, string $className): void
    {
        $firstArg = $methodCall->getArgs()[0];
        $customMessageArg = $methodCall->getArgs()[1] ?? null;
        $methodCall->name = new Identifier('assertInstanceOf');
        $methodCall->args = [new Arg(new ClassConstFetch(new FullyQualified($className), 'class')), $firstArg];
        if ($customMessageArg instanceof Arg) {
            $methodCall->args[] = $customMessageArg;
        }
    }
}
