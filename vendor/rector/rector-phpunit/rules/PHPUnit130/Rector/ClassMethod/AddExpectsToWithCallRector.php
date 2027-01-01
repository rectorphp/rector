<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit130\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Type\ObjectType;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\Enum\PHPUnitClassName;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\MethodName;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/sebastianbergmann/phpunit/issues/6507
 * @see \Rector\PHPUnit\Tests\PHPUnit130\Rector\ClassMethod\AddExpectsToWithCallRector\AddExpectsToWithCallRectorTest
 */
final class AddExpectsToWithCallRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var string[]
     */
    private const WITH_METHODS = ['with', 'withAnyParameters', 'withParameterSetsInOrder', 'withParameterSetsInAnyOrder', 'withParameterSetsInPartialOrder'];
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer, BetterNodeFinder $betterNodeFinder)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=13.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add expects() to mock method() call that uses with() in a test method, as with() without expects() is deprecated', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test(): void
    {
        $someMock = $this->createMock(SomeClass::class);
        $someMock->method('some')->with(100)->willReturn(200);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test(): void
    {
        $someMock = $this->createMock(SomeClass::class);
        $someMock->expects($this->atLeastOnce())->method('some')->with(100)->willReturn(200);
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
    public function refactor(Node $node): ?ClassMethod
    {
        // a mock from setUp() or a helper method might not be called in every test
        if ($this->isName($node, MethodName::SET_UP)) {
            return null;
        }
        if (!$this->testsNodeAnalyzer->isTestClassMethod($node)) {
            return null;
        }
        $hasChanged = \false;
        foreach ($this->betterNodeFinder->findInstancesOfScoped((array) $node->stmts, MethodCall::class) as $methodCall) {
            if (!$this->isNames($methodCall->name, self::WITH_METHODS)) {
                continue;
            }
            $topmostCall = $this->resolveTopmostCall($methodCall);
            if (!$this->isMockMethodCall($topmostCall)) {
                continue;
            }
            $topmostCall->var = new MethodCall($topmostCall->var, 'expects', [new Arg(new MethodCall(new Variable('this'), 'atLeastOnce'))]);
            $hasChanged = \true;
        }
        return $hasChanged ? $node : null;
    }
    private function resolveTopmostCall(MethodCall $methodCall): MethodCall
    {
        while ($methodCall->var instanceof MethodCall) {
            $methodCall = $methodCall->var;
        }
        return $methodCall;
    }
    private function isMockMethodCall(MethodCall $methodCall): bool
    {
        if (!$this->isName($methodCall->name, 'method')) {
            return \false;
        }
        if (!$methodCall->var instanceof Variable && !$methodCall->var instanceof PropertyFetch) {
            return \false;
        }
        return $this->isObjectType($methodCall->var, new ObjectType(PHPUnitClassName::MOCK_OBJECT));
    }
}
