<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Pest\NodeManipulator\ExpectMatcherManipulator;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectArrayFunctionToMatcherRector\ExpectArrayFunctionToMatcherRectorTest
 */
final class ExpectArrayFunctionToMatcherRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ExpectChainAnalyzer $expectChainAnalyzer;
    /**
     * @readonly
     */
    private ExpectMatcherManipulator $expectMatcherManipulator;
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer, ExpectMatcherManipulator $expectMatcherManipulator)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
        $this->expectMatcherManipulator = $expectMatcherManipulator;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        // toBeList() exists since Pest 2.34.8
        return new ComposerPackageConstraint('pestphp/pest', '>=2.34.8');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expect() of an array function check to the specific matcher, e.g. toContain() or toHaveKey()', [new CodeSample(<<<'CODE_SAMPLE'
expect(in_array('admin', $roles, true))->toBeTrue();
expect(array_key_exists('id', $user))->toBeTrue();
expect(array_is_list($items))->toBeTrue();
expect(count($items))->toBe(count($expected));
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($roles)->toContain('admin');
expect($user)->toHaveKey('id');
expect($items)->toBeList();
expect($items)->toHaveSameSize($expected);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class, Return_::class, ArrowFunction::class];
    }
    /**
     * @param Expression|Return_|ArrowFunction $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->expr instanceof Expr) {
            return null;
        }
        $hasChanged = \false;
        foreach ($this->expectChainAnalyzer->findLastMatchers($node->expr) as $methodCall) {
            if ($this->refactorBooleanMatcher($methodCall) || $this->refactorSameSize($methodCall)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorBooleanMatcher(MethodCall $methodCall): bool
    {
        $valueCall = $this->expectChainAnalyzer->matchBooleanMatcherValueCall($methodCall);
        if ($valueCall === null) {
            return \false;
        }
        $funcCall = $valueCall->getArgs()[0]->value;
        if (!$funcCall instanceof FuncCall || !$this->expectChainAnalyzer->hasPositionalArgs($funcCall)) {
            return \false;
        }
        $match = $this->matchArrayIsList($funcCall);
        // toContain(), toHaveKey() and toHaveProperty() take no message in this place
        if ($match === null && $methodCall->getArgs() === []) {
            $match = $this->matchInArray($funcCall) ?? $this->matchArrayKeyExists($funcCall) ?? $this->matchPropertyExists($funcCall);
        }
        if ($match === null) {
            return \false;
        }
        [$value, $matcherName, $matcherArgs] = $match;
        $this->expectMatcherManipulator->replace($methodCall, $valueCall, $value, $matcherName, array_merge($matcherArgs, $methodCall->getArgs()), $this->isName($methodCall->name, 'toBeFalse'));
        return \true;
    }
    /**
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchArrayIsList(FuncCall $funcCall): ?array
    {
        if (!$this->isName($funcCall, 'array_is_list') || count($funcCall->getArgs()) !== 1) {
            return null;
        }
        return [$funcCall->getArgs()[0]->value, 'toBeList', []];
    }
    /**
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchInArray(FuncCall $funcCall): ?array
    {
        $args = $funcCall->getArgs();
        if (!$this->isName($funcCall, 'in_array') || count($args) !== 3) {
            return null;
        }
        // a loose in_array() compares with ==, toContainEqual() with the PHPUnit comparator, e.g. '1e1' and '10' differ
        $strict = $args[2]->value;
        if (!$strict instanceof ConstFetch || !$this->isName($strict, 'true')) {
            return null;
        }
        // toContain() checks a string for a substring
        [$needle, $haystack] = [$args[0]->value, $args[1]->value];
        if (!$this->getType($haystack)->isArray()->yes()) {
            return null;
        }
        return [$haystack, 'toContain', [new Arg($needle)]];
    }
    /**
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchArrayKeyExists(FuncCall $funcCall): ?array
    {
        $args = $funcCall->getArgs();
        if (!$this->isName($funcCall, 'array_key_exists') || count($args) !== 2) {
            return null;
        }
        [$key, $array] = [$args[0]->value, $args[1]->value];
        if (!$this->getType($array)->isArray()->yes()) {
            return null;
        }
        // toHaveKey() reads "a.b" as the key "b" in the array of key "a"
        $isPlainKey = $key instanceof String_ ? strpos($key->value, '.') === \false : $this->getType($key)->isInteger()->yes();
        if (!$isPlainKey) {
            return null;
        }
        return [$array, 'toHaveKey', [new Arg($key)]];
    }
    /**
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchPropertyExists(FuncCall $funcCall): ?array
    {
        $args = $funcCall->getArgs();
        if (!$this->isName($funcCall, 'property_exists') || count($args) !== 2) {
            return null;
        }
        // property_exists() also takes a class name
        [$object, $property] = [$args[0]->value, $args[1]->value];
        if (!$this->getType($object)->isObject()->yes() || !$this->getType($property)->isString()->yes()) {
            return null;
        }
        return [$object, 'toHaveProperty', [new Arg($property)]];
    }
    /**
     * Changes expect(count($items))->toBe(count($expected)) to expect($items)->toHaveSameSize($expected)
     */
    private function refactorSameSize(MethodCall $methodCall): bool
    {
        if (!$this->expectChainAnalyzer->isToBeCall($methodCall) || count($methodCall->getArgs()) > 2) {
            return \false;
        }
        $valueCall = $this->expectChainAnalyzer->matchValueCall($methodCall);
        if ($valueCall === null) {
            return \false;
        }
        if ($methodCall->isFirstClassCallable() || $valueCall->isFirstClassCallable()) {
            return \false;
        }
        $countable = $this->matchCountArgument($valueCall->getArgs()[0]->value);
        $expectedCountable = $this->matchCountArgument($methodCall->getArgs()[0]->value);
        if (!$countable instanceof Expr || !$expectedCountable instanceof Expr) {
            return \false;
        }
        $valueCall->args[0] = new Arg($countable);
        $methodCall->name = new Identifier('toHaveSameSize');
        $methodCall->args = array_merge([new Arg($expectedCountable)], array_slice($methodCall->getArgs(), 1));
        return \true;
    }
    private function matchCountArgument(Expr $expr): ?Expr
    {
        if (!$expr instanceof FuncCall || !$this->isName($expr, 'count')) {
            return null;
        }
        // count($items, COUNT_RECURSIVE) counts nested items too
        if (!$this->expectChainAnalyzer->hasPositionalArgs($expr) || count($expr->getArgs()) !== 1) {
            return null;
        }
        return $expr->getArgs()[0]->value;
    }
}
