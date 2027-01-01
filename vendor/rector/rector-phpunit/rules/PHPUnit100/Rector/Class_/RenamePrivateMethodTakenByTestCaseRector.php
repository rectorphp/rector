<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit100\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\MagicConst\Class_ as MagicConstClass;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeVisitor;
use PHPStan\Reflection\ClassReflection;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * A private method with the name of a TestCase method is a fatal error
 *
 * @see \Rector\PHPUnit\Tests\PHPUnit100\Rector\Class_\RenamePrivateMethodTakenByTestCaseRector\RenamePrivateMethodTakenByTestCaseRectorTest
 */
final class RenamePrivateMethodTakenByTestCaseRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * The public and protected methods TestCase has in PHPUnit 10.5 to 12.5 and had not in 9.6
     *
     * @var string[]
     */
    private const TEST_CASE_METHODS = ['createConfiguredStub', 'createMockForIntersectionOfInterfaces', 'createStubForIntersectionOfInterfaces', 'dataSetAsString', 'dataSetAsStringWithData', 'dependencyInput', 'expectErrorLog', 'expectsOutput', 'expectUserDeprecationMessage', 'expectUserDeprecationMessageMatches', 'getStubBuilder', 'groups', 'hasDependencyInput', 'hasUnexpectedOutput', 'invokeTestMethod', 'name', 'nameWithDataSet', 'numberOfAssertionsPerformed', 'output', 'provideAdditionalInformation', 'providedData', 'registerFailureType', 'registerMockObjectsFromTestArgumentsRecursively', 'result', 'setBackupGlobalsExcludeList', 'setBackupStaticProperties', 'setBackupStaticPropertiesExcludeList', 'setData', 'size', 'status', 'transformException', 'valueObjectForEvents', 'wasPrepared'];
    /**
     * @var string
     */
    private const SUFFIX = 'Of';
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer, ReflectionResolver $reflectionResolver)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->reflectionResolver = $reflectionResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=10.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename private method of a test case, when PHPUnit 10+ added a method of the same name to TestCase, e.g. status() or name()', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test()
    {
        $this->assertSame('active', $this->status(1));
    }

    private function status(int $id): string
    {
        return 'active';
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test()
    {
        $this->assertSame('active', $this->statusOf(1));
    }

    private function statusOf(int $id): string
    {
        return 'active';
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
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Class_
    {
        $takenMethodNames = $this->resolveTakenPrivateMethodNames($node);
        if ($takenMethodNames === []) {
            return null;
        }
        if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        $classReflection = $this->reflectionResolver->resolveClassReflection($node);
        if (!$classReflection instanceof ClassReflection) {
            return null;
        }
        $newNamesByOldName = [];
        foreach ($takenMethodNames as $takenMethodName) {
            $newName = $takenMethodName . self::SUFFIX;
            if ($this->isUsedElsewhere($classReflection, $takenMethodName, $newName)) {
                continue;
            }
            $newNamesByOldName[strtolower($takenMethodName)] = $newName;
        }
        if ($newNamesByOldName === []) {
            return null;
        }
        foreach ($node->getMethods() as $classMethod) {
            $newName = $newNamesByOldName[$classMethod->name->toLowerString()] ?? null;
            if ($newName !== null) {
                $classMethod->name = new Identifier($newName);
            }
        }
        $this->renameUses($node, $newNamesByOldName);
        return $node;
    }
    /**
     * @return string[]
     */
    private function resolveTakenPrivateMethodNames(Class_ $class): array
    {
        $takenMethodNames = [];
        $testCaseMethods = array_map(\Closure::fromCallable('strtolower'), self::TEST_CASE_METHODS);
        foreach ($class->getMethods() as $classMethod) {
            if ($classMethod->isPrivate() && in_array($classMethod->name->toLowerString(), $testCaseMethods, \true)) {
                $takenMethodNames[] = $classMethod->name->toString();
            }
        }
        return $takenMethodNames;
    }
    /**
     * The class, its parent or trait has the new name already, or a trait asks for the old one
     */
    private function isUsedElsewhere(ClassReflection $classReflection, string $oldName, string $newName): bool
    {
        if ($classReflection->hasNativeMethod($newName)) {
            return \true;
        }
        $found = \false;
        foreach ($classReflection->getTraits(\true) as $traitReflection) {
            if ($traitReflection->hasNativeMethod($oldName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * @param array<string, string> $newNamesByOldName
     */
    private function renameUses(Class_ $class, array $newNamesByOldName): void
    {
        $className = $this->getName($class);
        $this->traverseNodesWithCallable($class->stmts, function (Node $node) use ($className, $newNamesByOldName) {
            // $this is another object there
            if ($node instanceof Class_) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if ($node instanceof Array_) {
                return $this->renameArrayCallable($node, $className, $newNamesByOldName);
            }
            if (!$this->isOwnCall($node, $className)) {
                return null;
            }
            /** @var MethodCall|NullsafeMethodCall|StaticCall $node */
            if (!$node->name instanceof Identifier) {
                return null;
            }
            $newName = $newNamesByOldName[$node->name->toLowerString()] ?? null;
            if ($newName === null) {
                return null;
            }
            $node->name = new Identifier($newName);
            return $node;
        });
    }
    /**
     * @param array<string, string> $newNamesByOldName
     */
    private function renameArrayCallable(Array_ $array, ?string $className, array $newNamesByOldName): ?Array_
    {
        if (count($array->items) !== 2) {
            return null;
        }
        [$objectItem, $methodItem] = $array->items;
        if ($objectItem->key instanceof Expr || $methodItem->key instanceof Expr) {
            return null;
        }
        if (!$methodItem->value instanceof String_ || !$this->isOwnObject($objectItem->value, $className)) {
            return null;
        }
        $newName = $newNamesByOldName[strtolower($methodItem->value->value)] ?? null;
        if ($newName === null) {
            return null;
        }
        $methodItem->value = new String_($newName);
        return $array;
    }
    private function isOwnCall(Node $node, ?string $className): bool
    {
        if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
            return $this->isThis($node->var);
        }
        return $node instanceof StaticCall && $this->isOwnClass($node->class, $className);
    }
    private function isOwnObject(Expr $expr, ?string $className): bool
    {
        if ($expr instanceof MagicConstClass) {
            return \true;
        }
        if ($expr instanceof ClassConstFetch) {
            return $this->isName($expr->name, 'class') && $this->isOwnClass($expr->class, $className);
        }
        return $this->isThis($expr);
    }
    private function isThis(Expr $expr): bool
    {
        return $expr instanceof Variable && $this->isName($expr, 'this');
    }
    private function isOwnClass(Node $node, ?string $className): bool
    {
        if ($this->isNames($node, ['self', 'static'])) {
            return \true;
        }
        return $className !== null && $this->isName($node, $className);
    }
}
