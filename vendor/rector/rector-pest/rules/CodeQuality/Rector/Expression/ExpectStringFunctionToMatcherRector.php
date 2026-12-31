<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Int_;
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
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectStringFunctionToMatcherRector\ExpectStringFunctionToMatcherRectorTest
 */
final class ExpectStringFunctionToMatcherRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ExpectChainAnalyzer $expectChainAnalyzer;
    /**
     * @readonly
     */
    private ExpectMatcherManipulator $expectMatcherManipulator;
    /**
     * @var array<string, string>
     */
    private const MATCHER_BY_CTYPE_FUNCTION = ['ctype_alnum' => 'toBeAlphaNumeric', 'ctype_alpha' => 'toBeAlpha', 'ctype_digit' => 'toBeDigits', 'ctype_lower' => 'toBeLowercase', 'ctype_upper' => 'toBeUppercase'];
    /**
     * @var array<string, string>
     */
    private const MATCHER_BY_AFFIX_FUNCTION = ['str_ends_with' => 'toEndWith', 'str_starts_with' => 'toStartWith'];
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer, ExpectMatcherManipulator $expectMatcherManipulator)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
        $this->expectMatcherManipulator = $expectMatcherManipulator;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        // toBeDigits() exists since Pest 2.16
        return new ComposerPackageConstraint('pestphp/pest', '>=2.16');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expect() of a string function check to the specific matcher, e.g. toContain() or toBeDigits()', [new CodeSample(<<<'CODE_SAMPLE'
expect(str_contains($title, 'Pest'))->toBeTrue();
expect(str_starts_with($path, '/tmp'))->toBeFalse();
expect(preg_match('/^\d+$/', $code))->toBe(1);
expect(ctype_digit($code))->toBeTrue();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($title)->toContain('Pest');
expect($path)->not->toStartWith('/tmp');
expect($code)->toMatch('/^\d+$/');
expect($code)->toBeDigits();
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
            if ($this->refactorBooleanMatcher($methodCall) || $this->refactorPregMatch($methodCall)) {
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
        $match = $this->matchCtype($funcCall) ?? $this->matchContains($funcCall, $methodCall) ?? $this->matchAffix($funcCall);
        if ($match === null) {
            return \false;
        }
        [$value, $matcherName, $matcherArgs] = $match;
        $this->expectMatcherManipulator->replace($methodCall, $valueCall, $value, $matcherName, array_merge($matcherArgs, $methodCall->getArgs()), $this->isName($methodCall->name, 'toBeFalse'));
        return \true;
    }
    /**
     * Pest casts the value to a string, ctype_*() reads an int as a character code
     *
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchCtype(FuncCall $funcCall): ?array
    {
        $functionName = $this->getName($funcCall);
        if ($functionName === null || !isset(self::MATCHER_BY_CTYPE_FUNCTION[$functionName])) {
            return null;
        }
        $args = $funcCall->getArgs();
        if (count($args) !== 1 || !$this->getType($args[0]->value)->isString()->yes()) {
            return null;
        }
        return [$args[0]->value, self::MATCHER_BY_CTYPE_FUNCTION[$functionName], []];
    }
    /**
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchContains(FuncCall $funcCall, MethodCall $methodCall): ?array
    {
        // toContain() takes only needles, no message
        if (!$this->isName($funcCall, 'str_contains') || $methodCall->getArgs() !== []) {
            return null;
        }
        $haystackAndNeedle = $this->matchStringHaystackAndNeedle($funcCall);
        if ($haystackAndNeedle === null) {
            return null;
        }
        return [$haystackAndNeedle[0], 'toContain', [new Arg($haystackAndNeedle[1])]];
    }
    /**
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchAffix(FuncCall $funcCall): ?array
    {
        $functionName = $this->getName($funcCall);
        if ($functionName === null || !isset(self::MATCHER_BY_AFFIX_FUNCTION[$functionName])) {
            return null;
        }
        $haystackAndNeedle = $this->matchStringHaystackAndNeedle($funcCall);
        if ($haystackAndNeedle === null) {
            return null;
        }
        // PHPUnit rejects an empty prefix or suffix, where str_starts_with() is true
        [$haystack, $needle] = $haystackAndNeedle;
        if (!$this->getType($needle)->isNonEmptyString()->yes()) {
            return null;
        }
        return [$haystack, self::MATCHER_BY_AFFIX_FUNCTION[$functionName], [new Arg($needle)]];
    }
    /**
     * @return array{Expr, Expr}|null
     */
    private function matchStringHaystackAndNeedle(FuncCall $funcCall): ?array
    {
        $args = $funcCall->getArgs();
        if (count($args) !== 2) {
            return null;
        }
        // the matchers check other values than a string differently
        if (!$this->getType($args[0]->value)->isString()->yes() || !$this->getType($args[1]->value)->isString()->yes()) {
            return null;
        }
        return [$args[0]->value, $args[1]->value];
    }
    /**
     * Changes expect(preg_match($pattern, $text))->toBe(1) to expect($text)->toMatch($pattern)
     */
    private function refactorPregMatch(MethodCall $methodCall): bool
    {
        if (!$this->expectChainAnalyzer->isToBeCall($methodCall)) {
            return \false;
        }
        $expected = $methodCall->getArgs()[0]->value;
        if (!$expected instanceof Int_ || $expected->value !== 1 || count($methodCall->getArgs()) > 2) {
            return \false;
        }
        $valueCall = $this->expectChainAnalyzer->matchValueCall($methodCall);
        if ($valueCall === null) {
            return \false;
        }
        if ($methodCall->isFirstClassCallable() || $valueCall->isFirstClassCallable()) {
            return \false;
        }
        $pregMatch = $valueCall->getArgs()[0]->value;
        if (!$pregMatch instanceof FuncCall || !$this->isName($pregMatch, 'preg_match')) {
            return \false;
        }
        // the matches or flags arguments read more than a match
        if (!$this->expectChainAnalyzer->hasPositionalArgs($pregMatch) || count($pregMatch->getArgs()) !== 2) {
            return \false;
        }
        [$pattern, $subject] = [$pregMatch->getArgs()[0]->value, $pregMatch->getArgs()[1]->value];
        if (!$this->getType($pattern)->isString()->yes() || !$this->getType($subject)->isString()->yes()) {
            return \false;
        }
        $valueCall->args[0] = new Arg($subject);
        $methodCall->name = new Identifier('toMatch');
        $methodCall->args = array_merge([new Arg($pattern)], array_slice($methodCall->getArgs(), 1));
        return \true;
    }
}
