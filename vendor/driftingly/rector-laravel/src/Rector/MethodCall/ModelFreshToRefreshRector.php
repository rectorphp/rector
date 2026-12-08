<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\PHPStan\ScopeFetcher;
use Rector\PHPUnit\Enum\PHPUnitClassName;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\ModelFreshToRefreshRector\ModelFreshToRefreshRectorTest;
/**
 * In tests, a fresh() result dereferenced on the spot cannot be null, so refresh() keeps the same check without the nullable type
 *
 * @see ModelFreshToRefreshRectorTest
 */
final class ModelFreshToRefreshRector extends AbstractRector
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @var string
     */
    private const MODEL_CLASS = 'Illuminate\Database\Eloquent\Model';
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use the non-nullable Model::refresh() instead of Model::fresh() when the result is dereferenced on the spot in tests', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

class SomeTest extends TestCase
{
    public function test()
    {
        $job = Job::create(['status' => 'pending']);

        $this->assertSame('done', $job->fresh()->status);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

class SomeTest extends TestCase
{
    public function test()
    {
        $job = Job::create(['status' => 'pending']);

        $this->assertSame('done', $job->refresh()->status);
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
        return [PropertyFetch::class, MethodCall::class];
    }
    /**
     * @param  PropertyFetch|MethodCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        $freshCall = $node->var;
        if (!$freshCall instanceof MethodCall || !$this->isName($freshCall->name, 'fresh') || $freshCall->args !== []) {
            return null;
        }
        if (!$this->isObjectType($freshCall->var, new ObjectType(self::MODEL_CLASS))) {
            return null;
        }
        if (!$this->isInTestScope($node)) {
            return null;
        }
        $freshCall->name = new Identifier('refresh');
        return $node;
    }
    private function isInTestScope(Node $node): bool
    {
        if ($this->testsNodeAnalyzer->isInTestClass($node)) {
            return \true;
        }
        // Pest closures: `@param-closure-this` on the test function makes `$this` a TestCase
        $scope = ScopeFetcher::fetch($node);
        if ($scope->isInClass() || !$scope->hasVariableType('this')->yes()) {
            return \false;
        }
        $thisType = $scope->getType(new Variable('this'));
        return (new ObjectType(PHPUnitClassName::TEST_CASE))->isSuperTypeOf($thisType)->yes();
    }
}
