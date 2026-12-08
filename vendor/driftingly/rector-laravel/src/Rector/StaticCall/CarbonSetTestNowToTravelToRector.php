<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\StaticCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use Rector\PHPStan\ScopeFetcher;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\Exception\PoorDocumentationException;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\StaticCall\CarbonSetTestNowToTravelToRector\CarbonSetTestNowToTravelToRectorTest;
/**
 * @see CarbonSetTestNowToTravelToRectorTest
 */
final class CarbonSetTestNowToTravelToRector extends AbstractRector
{
    /**
     * @var string
     */
    private const TEST_CASE_CLASS = 'Illuminate\Foundation\Testing\TestCase';
    /**
     * @throws PoorDocumentationException
     */
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use the `$this->travelTo()` method in Laravel\'s `TestCase` class instead of the `Carbon::setTestNow()` method.', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\TestCase;

class SomeTest extends TestCase
{
    public function test()
    {
        Carbon::setTestNow('2024-08-11');
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\TestCase;

class SomeTest extends TestCase
{
    public function test()
    {
        $this->travelTo('2024-08-11');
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
        return [StaticCall::class];
    }
    /**
     * @param  StaticCall  $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        $scope = ScopeFetcher::fetch($node);
        if (!$this->isInLaravelTestCaseScope($scope)) {
            return null;
        }
        if (!$this->isName($node->name, 'setTestNow')) {
            return null;
        }
        if (!$this->isCarbon($node->class)) {
            return null;
        }
        $args = $node->args === [] ? [new Arg($this->nodeFactory->createNull())] : $node->args;
        return $this->nodeFactory->createMethodCall(new Variable('this'), 'travelTo', $args);
    }
    private function isInLaravelTestCaseScope(Scope $scope): bool
    {
        // Static methods (e.g. data providers) and static closures have no `$this` to call
        // `travelTo()` on, so rewriting there would produce a fatal error.
        if (!$scope->hasVariableType('this')->yes()) {
            return \false;
        }
        if ($scope->isInClass()) {
            return $scope->getClassReflection()->is(self::TEST_CASE_CLASS);
        }
        // Pest / other closures: `@param-closure-this` on the test runner makes `$this` a TestCase.
        $thisType = $scope->getType(new Variable('this'));
        $objectType = new ObjectType(self::TEST_CASE_CLASS);
        return $objectType->isSuperTypeOf($thisType)->yes();
    }
    private function isCarbon(Node $node): bool
    {
        return $this->isObjectType($node, new ObjectType('RectorPrefix202612\Carbon\Carbon')) || $this->isObjectType($node, new ObjectType('RectorPrefix202612\Carbon\CarbonImmutable')) || $this->isObjectType($node, new ObjectType('Illuminate\Support\Carbon'));
    }
}
