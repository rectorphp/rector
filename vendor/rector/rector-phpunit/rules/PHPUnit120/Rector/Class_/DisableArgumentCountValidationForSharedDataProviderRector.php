<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit120\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\PHPUnit\Enum\PHPUnitAttribute;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\PHPUnit\NodeFinder\DataProviderClassMethodFinder;
use Rector\PHPUnit\NodeFinder\DataSetArrayFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * The $validateArgumentCount parameter was added in PHPUnit 12.4
 *
 * @see https://github.com/sebastianbergmann/phpunit/blob/12.4.0/src/Framework/Attributes/DataProvider.php
 *
 * @see \Rector\PHPUnit\Tests\PHPUnit120\Rector\Class_\DisableArgumentCountValidationForSharedDataProviderRector\DisableArgumentCountValidationForSharedDataProviderRectorTest
 */
final class DisableArgumentCountValidationForSharedDataProviderRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @readonly
     */
    private DataProviderClassMethodFinder $dataProviderClassMethodFinder;
    /**
     * @readonly
     */
    private DataSetArrayFinder $dataSetArrayFinder;
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer, DataProviderClassMethodFinder $dataProviderClassMethodFinder, DataSetArrayFinder $dataSetArrayFinder)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->dataProviderClassMethodFinder = $dataProviderClassMethodFinder;
        $this->dataSetArrayFinder = $dataSetArrayFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=12.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Disable argument count validation in `#[DataProvider]`, when the data provider gives more arguments than the test method accepts', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    #[DataProvider('provideData')]
    public function testContent(string $content): void
    {
    }

    #[DataProvider('provideData')]
    public function testSize(string $content, int $size): void
    {
    }

    public static function provideData(): array
    {
        return [['first', 5]];
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    #[DataProvider('provideData', false)]
    public function testContent(string $content): void
    {
    }

    #[DataProvider('provideData')]
    public function testSize(string $content, int $size): void
    {
    }

    public static function provideData(): array
    {
        return [['first', 5]];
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
    public function refactor(Node $node): ?Node
    {
        if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        $givenCounts = $this->resolveGivenCounts($node);
        $hasChanged = \false;
        foreach ($node->getMethods() as $classMethod) {
            // PHPUnit does not validate the count here
            if (array_any($classMethod->params, static fn(Param $param): bool => $param->variadic)) {
                continue;
            }
            foreach ($this->findDataProviderAttributes($classMethod) as $attribute) {
                $dataProviderName = $this->matchDataProviderName($attribute);
                if ($dataProviderName === null || count($attribute->args) !== 1) {
                    continue;
                }
                if ($givenCounts[$dataProviderName] <= count($classMethod->params)) {
                    continue;
                }
                $attribute->args[] = new Arg($this->nodeFactory->createFalse());
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    /**
     * The highest count of arguments the data provider gives, by its data sets and by params its test methods require
     *
     * @return array<string, int>
     */
    private function resolveGivenCounts(Class_ $class): array
    {
        $givenCounts = [];
        foreach ($class->getMethods() as $classMethod) {
            $requiredParams = array_filter($classMethod->params, static fn(Param $param): bool => !$param->default instanceof Node && !$param->variadic);
            foreach ($this->findDataProviderAttributes($classMethod) as $attribute) {
                $dataProviderName = $this->matchDataProviderName($attribute);
                if ($dataProviderName === null) {
                    continue;
                }
                $givenCounts[$dataProviderName] = max($givenCounts[$dataProviderName] ?? $this->countDataSetItems($class, $dataProviderName), count($requiredParams));
            }
        }
        return $givenCounts;
    }
    /**
     * Count of items in the biggest literal data set
     */
    private function countDataSetItems(Class_ $class, string $dataProviderName): int
    {
        $dataProviderClassMethod = $class->getMethod($dataProviderName);
        if (!$dataProviderClassMethod instanceof ClassMethod) {
            return 0;
        }
        $itemCounts = [0];
        foreach ($this->dataSetArrayFinder->find($dataProviderClassMethod) as $dataSetArray) {
            // an unpacked item can be empty
            $itemCounts[] = count(array_filter($dataSetArray->items, static fn(ArrayItem $arrayItem): bool => !$arrayItem->unpack));
        }
        return max($itemCounts);
    }
    /**
     * @return Attribute[]
     */
    private function findDataProviderAttributes(ClassMethod $classMethod): array
    {
        return $this->dataProviderClassMethodFinder->findAttributesByClass($classMethod, PHPUnitAttribute::DATA_PROVIDER);
    }
    private function matchDataProviderName(Attribute $attribute): ?string
    {
        $firstArg = $attribute->args[0] ?? null;
        if (!$firstArg instanceof Arg || $firstArg->name instanceof Identifier) {
            return null;
        }
        return $firstArg->value instanceof String_ ? strtolower($firstArg->value->value) : null;
    }
}
