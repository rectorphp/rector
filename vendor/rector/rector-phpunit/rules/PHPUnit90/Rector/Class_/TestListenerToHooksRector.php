<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit90\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Type\ObjectType;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\Enum\PHPUnitClassName;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/sebastianbergmann/phpunit/issues/3388
 * @changelog https://github.com/sebastianbergmann/phpunit/commit/34a0abd8b56a4a9de83c9e56384f462541a0f939
 *
 * @changelog https://github.com/sebastianbergmann/phpunit/tree/master/src/Runner/Hook
 * @see \Rector\PHPUnit\Tests\PHPUnit90\Rector\Class_\TestListenerToHooksRector\TestListenerToHooksRectorTest
 */
final class TestListenerToHooksRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * inherited from the PHPUnit 9.0 set; the hook interfaces were removed in PHPUnit 10.0
     */
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=9.0 <10.0');
    }
    /**
     * @var array<string, array<class-string|string>>
     */
    private const LISTENER_METHOD_TO_HOOK_INTERFACES = [
        'addIncompleteTest' => ['PHPUnit\Runner\AfterIncompleteTestHook', 'executeAfterIncompleteTest'],
        'addRiskyTest' => ['PHPUnit\Runner\AfterRiskyTestHook', 'executeAfterRiskyTest'],
        'addSkippedTest' => ['PHPUnit\Runner\AfterSkippedTestHook', 'executeAfterSkippedTest'],
        'addError' => ['PHPUnit\Runner\AfterTestErrorHook', 'executeAfterTestError'],
        'addFailure' => ['PHPUnit\Runner\AfterTestFailureHook', 'executeAfterTestFailure'],
        'addWarning' => ['PHPUnit\Runner\AfterTestWarningHook', 'executeAfterTestWarning'],
        # test
        'startTest' => ['PHPUnit\Runner\BeforeTestHook', 'executeBeforeTest'],
        'endTest' => ['PHPUnit\Runner\AfterTestHook', 'executeAfterTest'],
        # suite
        'startTestSuite' => ['PHPUnit\Runner\BeforeFirstTestHook', 'executeBeforeFirstTest'],
        'endTestSuite' => ['PHPUnit\Runner\AfterLastTestHook', 'executeAfterLastTest'],
    ];
    /**
     * param types of the hook method, as declared by the hook interface
     *
     * @var array<string, string[]>
     */
    private const LISTENER_METHOD_TO_HOOK_PARAM_TYPES = ['addIncompleteTest' => ['string', 'string', 'float'], 'addRiskyTest' => ['string', 'string', 'float'], 'addSkippedTest' => ['string', 'string', 'float'], 'addError' => ['string', 'string', 'float'], 'addFailure' => ['string', 'string', 'float'], 'addWarning' => ['string', 'string', 'float'], 'startTest' => ['string'], 'endTest' => ['string', 'float'], 'startTestSuite' => [], 'endTestSuite' => []];
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Refactor "*TestListener.php" to particular "*Hook.php" files', [new CodeSample(<<<'CODE_SAMPLE'
namespace App\Tests;

use PHPUnit\Framework\TestListener;

final class BeforeListHook implements TestListener
{
    public function addError(Test $test, \Throwable $t, float $time): void
    {
    }

    public function addWarning(Test $test, Warning $e, float $time): void
    {
    }

    public function addFailure(Test $test, AssertionFailedError $e, float $time): void
    {
    }

    public function addIncompleteTest(Test $test, \Throwable $t, float $time): void
    {
    }

    public function addRiskyTest(Test $test, \Throwable $t, float $time): void
    {
    }

    public function addSkippedTest(Test $test, \Throwable $t, float $time): void
    {
    }

    public function startTestSuite(TestSuite $suite): void
    {
    }

    public function endTestSuite(TestSuite $suite): void
    {
    }

    public function startTest(Test $test): void
    {
        echo 'start test!';
    }

    public function endTest(Test $test, float $time): void
    {
        echo $time;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
namespace App\Tests;

final class BeforeListHook implements \PHPUnit\Runner\BeforeTestHook, \PHPUnit\Runner\AfterTestHook
{
    public function executeBeforeTest(string $test): void
    {
        echo 'start test!';
    }

    public function executeAfterTest(string $test, float $time): void
    {
        echo $time;
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * List of nodes this class checks, classes that implement @see \PhpParser\Node
     *
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }
    /**
     * Process Node of matched type
     *
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isObjectType($node, new ObjectType(PHPUnitClassName::TEST_LISTENER))) {
            return null;
        }
        foreach ($node->getMethods() as $classMethod) {
            if ($this->isParamWithChangedTypeUsed($classMethod)) {
                return null;
            }
        }
        foreach ($node->implements as $key => $implement) {
            if (!$this->isName($implement, PHPUnitClassName::TEST_LISTENER)) {
                continue;
            }
            unset($node->implements[$key]);
        }
        foreach ($node->stmts as $key => $classStmt) {
            if (!$classStmt instanceof ClassMethod) {
                continue;
            }
            $this->processClassMethod($node, $key, $classStmt);
        }
        return $node;
    }
    private function processClassMethod(Class_ $class, int $classMethodPosition, ClassMethod $classMethod): void
    {
        foreach (self::LISTENER_METHOD_TO_HOOK_INTERFACES as $methodName => $hookClassAndMethod) {
            /** @var string $methodName */
            if (!$this->isName($classMethod, $methodName)) {
                continue;
            }
            // remove empty methods
            if ($classMethod->stmts === [] || $classMethod->stmts === null) {
                unset($class->stmts[$classMethodPosition]);
            } else {
                $class->implements[] = new FullyQualified($hookClassAndMethod[0]);
                $classMethod->name = new Identifier($hookClassAndMethod[1]);
                $this->changeParamTypesToHookOnes($classMethod, $methodName);
            }
        }
    }
    private function changeParamTypesToHookOnes(ClassMethod $classMethod, string $methodName): void
    {
        $hookParamTypes = self::LISTENER_METHOD_TO_HOOK_PARAM_TYPES[$methodName];
        // suite hooks have no params
        $classMethod->params = array_slice($classMethod->params, 0, count($hookParamTypes));
        foreach ($hookParamTypes as $position => $hookParamType) {
            if (!isset($classMethod->params[$position])) {
                continue;
            }
            $classMethod->params[$position]->type = new Identifier($hookParamType);
        }
    }
    /**
     * the hook passes test name and message as strings, so a body working with the original objects would break
     */
    private function isParamWithChangedTypeUsed(ClassMethod $classMethod): bool
    {
        if ($classMethod->stmts === null || $classMethod->stmts === []) {
            return \false;
        }
        foreach (self::LISTENER_METHOD_TO_HOOK_PARAM_TYPES as $methodName => $hookParamTypes) {
            if (!$this->isName($classMethod, $methodName)) {
                continue;
            }
            foreach ($classMethod->params as $position => $param) {
                $hookParamType = $hookParamTypes[$position] ?? null;
                if ($hookParamType !== null && $param->type instanceof Identifier && $this->isName($param->type, $hookParamType)) {
                    continue;
                }
                $paramName = $this->getName($param->var);
                $isUsed = (bool) $this->betterNodeFinder->findFirst($classMethod->stmts, fn(Node $node): bool => $node instanceof Variable && $this->isName($node, (string) $paramName));
                if ($isUsed) {
                    return \true;
                }
            }
        }
        return \false;
    }
}
