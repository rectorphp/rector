<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit110\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Return_;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/sebastianbergmann/phpunit/blob/11.0.0/ChangeLog-11.0.md
 * @see https://github.com/sebastianbergmann/phpunit/pull/5225
 * @see \Rector\PHPUnit\Tests\PHPUnit100\Rector\Class_\StaticDataProviderClassMethodRector\StaticDataProviderClassMethodRectorTest
 */
final class NamedArgumentForDataProviderRector extends AbstractRector implements ComposerPackageConstraintInterface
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
     * inherited from the PHPUnit 11.0 set
     */
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=11.0');
    }
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer, BetterNodeFinder $betterNodeFinder)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change the array-index names to the argument name of the dataProvider', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public static function dataProviderArray(): array
    {
        return [
            [
                'keyA' => true,
                'keyB' => false,
            ]
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dataProviderArray')]
    public function testFilter(bool $changeToKeyA, bool $changeToKeyB): void
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public static function dataProviderArray(): array
    {
        return [
            [
                'changeToKeyA' => true,
                'changeToKeyB' => false,
            ]
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dataProviderArray')]
    public function testFilter(bool $changeToKeyA, bool $changeToKeyB): void
    {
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
    public function refactor(Node $node): ?\PhpParser\Node
    {
        if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        $wasChanged = \false;
        foreach ($node->getMethods() as $classMethod) {
            if (!$classMethod->isPublic()) {
                continue;
            }
            if ($classMethod->getParams() === []) {
                continue;
            }
            $dataProviderMethodNames = $this->getDataProviderMethodNames($classMethod);
            if ($dataProviderMethodNames === []) {
                continue;
            }
            foreach ($dataProviderMethodNames as $dataProviderMethodName) {
                $dataProviderMethod = $node->getMethod($dataProviderMethodName);
                if ($dataProviderMethod === null) {
                    continue;
                }
                $namedArgumentsFromTestClass = $this->getNamedArguments($classMethod);
                foreach ($this->extractDataProviderArrayItem($dataProviderMethod) as $dataProviderArrayItem) {
                    if (!$this->isVariadic($classMethod) && $this->addMissingKeys($dataProviderArrayItem, $namedArgumentsFromTestClass)) {
                        $wasChanged = \true;
                        continue;
                    }
                    if ($this->refactorArrayKey($dataProviderArrayItem, $namedArgumentsFromTestClass)) {
                        $wasChanged = \true;
                    }
                }
            }
        }
        return $wasChanged ? $node : null;
    }
    /**
     * @return list<string>
     */
    public function getNamedArguments(ClassMethod $classMethod): array
    {
        $dataProviderNameMapping = [];
        foreach ($classMethod->getParams() as $param) {
            if ($param->var instanceof Variable) {
                $dataProviderNameMapping[] = $this->getName($param->var);
            }
        }
        return array_values(array_filter($dataProviderNameMapping));
    }
    /**
     * @param array<Node\Stmt> $stmts
     * @return array<string, Array_>
     */
    public function getResolvedVariables(array $stmts): array
    {
        $variables = [];
        foreach ($stmts as $stmt) {
            if (!$stmt instanceof Expression) {
                continue;
            }
            if (!$stmt->expr instanceof Assign) {
                continue;
            }
            if (!$stmt->expr->var instanceof Variable) {
                continue;
            }
            if (!$stmt->expr->expr instanceof Array_) {
                continue;
            }
            $variableName = $this->getName($stmt->expr->var);
            if ($variableName === null) {
                continue;
            }
            $variables[$variableName] = $stmt->expr->expr;
        }
        return $variables;
    }
    /**
     * @return list<string>
     */
    private function getDataProviderMethodNames(ClassMethod $classMethod): array
    {
        $dataProviderMethodNames = [];
        $attributeClassName = 'PHPUnit\Framework\Attributes\DataProvider';
        foreach ($classMethod->attrGroups as $attributeGroup) {
            foreach ($attributeGroup->attrs as $attribute) {
                if (!$this->isName($attribute->name, $attributeClassName)) {
                    continue;
                }
                foreach ($attribute->args as $arg) {
                    if ($arg->value instanceof String_) {
                        $dataProviderMethodNames[] = $arg->value->value;
                    }
                }
            }
        }
        return $dataProviderMethodNames;
    }
    private function isVariadic(ClassMethod $classMethod): bool
    {
        $found = \false;
        foreach ($classMethod->params as $param) {
            if ($param->variadic) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * An item without a key cannot follow a named one, as PHP fails on a positional argument after a named one
     *
     * @param list<string> $dataProviderNameMapping
     */
    private function addMissingKeys(Array_ $array, array $dataProviderNameMapping): bool
    {
        if (count($array->items) > count($dataProviderNameMapping)) {
            return \false;
        }
        $hasNamedItem = \false;
        $isMissingKey = \false;
        foreach ($array->items as $position => $arrayItem) {
            if ($arrayItem->unpack) {
                return \false;
            }
            if (!$arrayItem->key instanceof Expr) {
                $isMissingKey = $isMissingKey || $hasNamedItem;
                continue;
            }
            // the key must name the param on the same position
            if (!$arrayItem->key instanceof String_ || $arrayItem->key->value !== $dataProviderNameMapping[$position]) {
                return \false;
            }
            $hasNamedItem = \true;
        }
        if (!$isMissingKey) {
            return \false;
        }
        foreach ($array->items as $position => $arrayItem) {
            $arrayItem->key ??= new String_($dataProviderNameMapping[$position]);
        }
        return \true;
    }
    /**
     * @param list<string> $dataProviderNameMapping
     */
    private function refactorArrayKey(Array_ $array, array $dataProviderNameMapping): bool
    {
        $hasChanged = \false;
        $needToSetAllKeyNames = \false;
        $allArrayKeyNames = [];
        foreach ($array->items as $arrayItem) {
            if ($arrayItem->key instanceof String_) {
                $needToSetAllKeyNames = \true;
                $allArrayKeyNames[] = $arrayItem->key->value;
            }
        }
        // Skip already modified keys because they could be in a different order
        if (array_intersect($dataProviderNameMapping, $allArrayKeyNames) === $dataProviderNameMapping) {
            return \false;
        }
        // Skip already named arguments - optional parameters can be left out
        if ($allArrayKeyNames !== [] && array_diff($allArrayKeyNames, $dataProviderNameMapping) === []) {
            return \false;
        }
        foreach ($array->items as $arrayIndex => $arrayItem) {
            if (!isset($dataProviderNameMapping[$arrayIndex])) {
                continue;
            }
            if ($arrayItem->key === null && $needToSetAllKeyNames) {
                $arrayItem->key = String_::fromString($dataProviderNameMapping[$arrayIndex]);
            }
            if ($arrayItem->key instanceof String_ && $arrayItem->key->value !== $dataProviderNameMapping[$arrayIndex]) {
                $arrayItem->key->value = $dataProviderNameMapping[$arrayIndex];
                $hasChanged = \true;
            }
        }
        return $hasChanged;
    }
    /**
     * @return iterable<Array_>
     */
    private function extractDataProviderArrayItem(ClassMethod $classMethod): iterable
    {
        $stmts = $classMethod->getStmts() ?? [];
        $resolvedVariables = $this->getResolvedVariables($stmts);
        foreach ($this->betterNodeFinder->findInstancesOfInFunctionLikeScoped($classMethod, Yield_::class) as $yield) {
            if ($yield->value instanceof Array_) {
                yield $yield->value;
            }
        }
        foreach ($this->betterNodeFinder->findInstancesOfInFunctionLikeScoped($classMethod, Foreach_::class) as $foreach) {
            $variableName = $this->matchYieldedVariableName($foreach);
            if ($variableName === null || !isset($resolvedVariables[$variableName])) {
                continue;
            }
            // the array is read or changed elsewhere, its keys might be needed there
            if (!$this->isOnlyAssignedAndIterated($classMethod, $variableName)) {
                continue;
            }
            foreach ($resolvedVariables[$variableName]->items as $arrayItem) {
                if ($arrayItem->value instanceof Array_) {
                    yield $arrayItem->value;
                }
            }
        }
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Return_ && $stmt->expr instanceof Array_) {
                $dataProviderTestCases = $stmt->expr;
                foreach ($dataProviderTestCases->items as $dataProviderTestCase) {
                    $arrayItem = $dataProviderTestCase->value;
                    if ($arrayItem instanceof Array_) {
                        yield $arrayItem;
                    }
                    $variableName = $this->getName($arrayItem);
                    if ($arrayItem instanceof Variable && $variableName !== null && isset($resolvedVariables[$variableName])) {
                        $dataProviderList = $resolvedVariables[$variableName];
                        foreach ($dataProviderList->items as $dataProviderItem) {
                            if ($dataProviderItem->value instanceof Array_) {
                                yield $dataProviderItem->value;
                            }
                        }
                    }
                }
            }
        }
    }
    /**
     * Matches "$cases" in: foreach ($cases as $key => $case) { yield $key => $case; }
     */
    private function matchYieldedVariableName(Foreach_ $foreach): ?string
    {
        if ($foreach->byRef || !$foreach->expr instanceof Variable || !$foreach->valueVar instanceof Variable) {
            return null;
        }
        if (count($foreach->stmts) !== 1) {
            return null;
        }
        $onlyStmt = $foreach->stmts[0];
        if (!$onlyStmt instanceof Expression || !$onlyStmt->expr instanceof Yield_) {
            return null;
        }
        if (!$this->nodeComparator->areNodesEqual($onlyStmt->expr->value, $foreach->valueVar)) {
            return null;
        }
        return $this->getName($foreach->expr);
    }
    private function isOnlyAssignedAndIterated(ClassMethod $classMethod, string $variableName): bool
    {
        $variables = $this->betterNodeFinder->find($classMethod, fn(Node $node): bool => $node instanceof Variable && $this->isName($node, $variableName));
        return count($variables) === 2;
    }
}
