<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\DeadCode\SideEffect\PureFunctionDetector;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\PHPUnit\NodeFinder\DataProviderClassMethodFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\PHPUnit\Tests\CodeQuality\Rector\Class_\RemoveExtraDataProviderItemsRector\RemoveExtraDataProviderItemsRectorTest
 */
final class RemoveExtraDataProviderItemsRector extends AbstractRector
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
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private PureFunctionDetector $pureFunctionDetector;
    /**
     * @var string[]
     */
    private const FUNC_ARGS_FUNCTIONS = ['func_get_args', 'func_get_arg', 'func_num_args'];
    /**
     * Test case methods that return the whole data set
     *
     * @var string[]
     */
    private const PROVIDED_DATA_METHODS = ['providedData', 'getProvidedData'];
    /**
     * @var array<class-string<Expr>>
     */
    private const SIDE_EFFECT_NODE_TYPES = [MethodCall::class, NullsafeMethodCall::class, StaticCall::class, Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PreDec::class, PostInc::class, PostDec::class, Yield_::class, YieldFrom::class, Include_::class, Throw_::class, Exit_::class];
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer, DataProviderClassMethodFinder $dataProviderClassMethodFinder, BetterNodeFinder $betterNodeFinder, PureFunctionDetector $pureFunctionDetector)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->dataProviderClassMethodFinder = $dataProviderClassMethodFinder;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->pureFunctionDetector = $pureFunctionDetector;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove extra data provider items, that the test method does not accept', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    #[DataProvider('provideData')]
    public function test(string $content): void
    {
    }

    public static function provideData(): array
    {
        return [
            ['first', 1],
            ['second', 2],
        ];
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    #[DataProvider('provideData')]
    public function test(string $content): void
    {
    }

    public static function provideData(): array
    {
        return [
            ['first'],
            ['second'],
        ];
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
        // child classes can use the data provider too
        if ($node->isAbstract()) {
            return null;
        }
        if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        $hasChanged = \false;
        foreach ($this->resolveAcceptedCounts($node) as $dataProviderName => $acceptedCount) {
            $dataProviderClassMethod = $node->getMethod($dataProviderName);
            if (!$dataProviderClassMethod instanceof ClassMethod) {
                continue;
            }
            $extraArrays = $this->findArraysWithExtraItems($dataProviderClassMethod, $acceptedCount);
            if ($extraArrays === []) {
                continue;
            }
            if ($this->isUsedElsewhere($node, $dataProviderClassMethod)) {
                continue;
            }
            foreach ($extraArrays as $extraArray) {
                $extraArray->items = array_slice($extraArray->items, 0, $acceptedCount);
            }
            $hasChanged = \true;
        }
        return $hasChanged ? $node : null;
    }
    /**
     * The highest count of params, out of all test methods that use the data provider
     *
     * @return array<string, int>
     */
    private function resolveAcceptedCounts(Class_ $class): array
    {
        $acceptedCounts = [];
        foreach ($class->getMethods() as $classMethod) {
            $dataProviderNames = $this->dataProviderClassMethodFinder->findDataProviderNamesForClassMethod($classMethod);
            foreach ($dataProviderNames as $dataProviderName) {
                $dataProviderName = strtolower($dataProviderName);
                $acceptedCounts[$dataProviderName] = max($acceptedCounts[$dataProviderName] ?? 0, $this->acceptsAnyCount($classMethod) ? \PHP_INT_MAX : count($classMethod->params));
            }
        }
        // a test method without params only repeats itself
        return array_filter($acceptedCounts);
    }
    private function acceptsAnyCount(ClassMethod $classMethod): bool
    {
        foreach ($classMethod->params as $param) {
            if ($param->variadic) {
                return \true;
            }
        }
        return $this->betterNodeFinder->findFirst((array) $classMethod->stmts, fn(Node $node): bool => $node instanceof FuncCall && $this->isNames($node, self::FUNC_ARGS_FUNCTIONS)) instanceof Node;
    }
    /**
     * @return Array_[]
     */
    private function findArraysWithExtraItems(ClassMethod $classMethod, int $acceptedCount): array
    {
        // the array shape would not match anymore
        if (strpos((string) (($nullsafeVariable1 = $classMethod->getDocComment()) ? $nullsafeVariable1->getText() : null), 'array{') !== \false) {
            return [];
        }
        return array_filter($this->findDataSetArrays($classMethod), fn(Array_ $array): bool => $this->hasOnlyExtraItemsToRemove($array, $acceptedCount));
    }
    /**
     * @return Array_[]
     */
    private function findDataSetArrays(ClassMethod $classMethod): array
    {
        $dataSetArrays = [];
        foreach ($this->betterNodeFinder->findInstancesOfScoped([$classMethod], Yield_::class) as $yield) {
            if ($yield->value instanceof Array_) {
                $dataSetArrays[] = $yield->value;
            }
        }
        foreach ($this->betterNodeFinder->findReturnsScoped($classMethod) as $return) {
            if (!$return->expr instanceof Array_) {
                continue;
            }
            foreach ($return->expr->items as $arrayItem) {
                if ($arrayItem->value instanceof Array_ && !$arrayItem->unpack) {
                    $dataSetArrays[] = $arrayItem->value;
                }
            }
        }
        return $dataSetArrays;
    }
    private function hasOnlyExtraItemsToRemove(Array_ $array, int $acceptedCount): bool
    {
        if (count($array->items) <= $acceptedCount) {
            return \false;
        }
        foreach ($array->items as $position => $arrayItem) {
            // named arguments and unknown count
            if ($arrayItem->key instanceof Expr || $arrayItem->unpack) {
                return \false;
            }
            if ($position >= $acceptedCount && !$this->isRemovable($arrayItem)) {
                return \false;
            }
        }
        return !$this->hasTrailingComment($array);
    }
    /**
     * A comment after the last item is not part of any node
     */
    private function hasTrailingComment(Array_ $array): bool
    {
        $lastArrayItem = $array->items[array_key_last($array->items)];
        if (!$lastArrayItem instanceof ArrayItem) {
            return \false;
        }
        $oldTokens = $this->getFile()->getOldTokens();
        for ($i = $lastArrayItem->getEndTokenPos() + 1; $i < $array->getEndTokenPos(); ++$i) {
            // whitespace or comment
            if ($oldTokens[$i]->isIgnorable() && trim($oldTokens[$i]->text) !== '') {
                return \true;
            }
        }
        return \false;
    }
    private function isRemovable(ArrayItem $arrayItem): bool
    {
        if ($arrayItem->byRef || $arrayItem->getComments() !== []) {
            return \false;
        }
        if ($this->betterNodeFinder->findInstancesOfScoped([$arrayItem], self::SIDE_EFFECT_NODE_TYPES) !== []) {
            return \false;
        }
        $found = \true;
        foreach ($this->betterNodeFinder->findInstancesOfScoped([$arrayItem], FuncCall::class) as $funcCall) {
            if (!$this->pureFunctionDetector->detect($funcCall)) {
                $found = \false;
                break;
            }
        }
        return $found;
    }
    /**
     * Called directly, read as a whole data set or used by a test method of a parent class
     */
    private function isUsedElsewhere(Class_ $class, ClassMethod $dataProviderClassMethod): bool
    {
        $methodNames = array_merge([$this->getName($dataProviderClassMethod)], self::PROVIDED_DATA_METHODS);
        $call = $this->betterNodeFinder->findFirst($class->stmts, fn(Node $node): bool => ($node instanceof MethodCall || $node instanceof StaticCall) && $this->isNames($node->name, $methodNames));
        if ($call instanceof Node) {
            return \true;
        }
        $found = \false;
        foreach ($this->dataProviderClassMethodFinder->findInheritedDataProviderNames($class) as $dataProviderName) {
            if ($this->isName($dataProviderClassMethod, $dataProviderName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
