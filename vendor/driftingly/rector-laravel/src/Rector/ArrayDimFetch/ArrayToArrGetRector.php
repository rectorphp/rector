<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\ArrayDimFetch;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PHPStan\ScopeFetcher;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeVisitor\ArrayDimFetchContextNodeVisitor;
use RectorLaravel\NodeVisitor\ArrGetSkipNodeVisitor;
use RectorLaravel\Tests\Rector\ArrayDimFetch\ArrayToArrGetRector\ArrayToArrGetRectorTest;
/**
 * @see ArrayToArrGetRectorTest
 */
final class ArrayToArrGetRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Convert array access to Arr::get() method call, skips isset/empty checks, assignments, unset, and null coalesce with throw expressions', [new CodeSample(<<<'CODE_SAMPLE'
$array['key'];
$array['nested']['key'];
$array['key'] ?? 'default';
$array['nested']['key'] ?? 'default';
$array['key'] ?? throw new Exception('Required');
isset($array['key']);
empty($array['key']);
$array['key'] = 'value';
unset($array['key']);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
\Illuminate\Support\Arr::get($array, 'key');
\Illuminate\Support\Arr::get($array, 'nested.key');
\Illuminate\Support\Arr::get($array, 'key', 'default');
\Illuminate\Support\Arr::get($array, 'nested.key', 'default');
$array['key'] ?? throw new Exception('Required');
isset($array['key']);
empty($array['key']);
$array['key'] = 'value';
unset($array['key']);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ArrayDimFetch::class, Coalesce::class];
    }
    /**
     * @param  ArrayDimFetch|Coalesce  $node
     */
    public function refactor(Node $node): ?StaticCall
    {
        if ($node instanceof Coalesce) {
            return $this->refactorCoalesce($node);
        }
        if ($node->getAttribute(ArrGetSkipNodeVisitor::SKIP_ARR_GET) === \true) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_BEING_ASSIGNED) === \true) {
            return null;
        }
        // skip contexts that require a variable, e.g. $array['key']++ or sort($array['key'])
        if ($node->getAttribute(ArrayDimFetchContextNodeVisitor::IS_IN_WRITE_CONTEXT) === \true) {
            return null;
        }
        $scope = ScopeFetcher::fetch($node->var);
        if ($scope->isInExpressionAssign($node)) {
            return null;
        }
        return $this->createArrGetCall($node);
    }
    private function refactorCoalesce(Coalesce $coalesce): ?StaticCall
    {
        if (!$coalesce->left instanceof ArrayDimFetch) {
            return null;
        }
        if ($coalesce->right instanceof Throw_) {
            return null;
        }
        return $this->createArrGetCall($coalesce->left, $coalesce->right);
    }
    private function createArrGetCall(ArrayDimFetch $arrayDimFetch, ?Expr $defaultExpr = null): ?StaticCall
    {
        if (!$this->isValidArrayDimFetch($arrayDimFetch)) {
            return null;
        }
        $keyPath = $this->buildKeyPath($arrayDimFetch);
        if (!$keyPath instanceof Expr) {
            return null;
        }
        $expr = $this->getRootVariable($arrayDimFetch);
        $args = [new Arg($expr), new Arg($keyPath)];
        if ($defaultExpr instanceof Expr) {
            $args[] = new Arg($defaultExpr);
        }
        return new StaticCall(new FullyQualified('Illuminate\Support\Arr'), 'get', $args);
    }
    private function isValidArrayDimFetch(ArrayDimFetch $arrayDimFetch): bool
    {
        return $arrayDimFetch->dim instanceof Scalar;
    }
    private function buildKeyPath(ArrayDimFetch $arrayDimFetch): ?Expr
    {
        $keys = [];
        $current = $arrayDimFetch;
        while ($current instanceof ArrayDimFetch) {
            if (!$this->isValidArrayDimFetch($current)) {
                return null;
            }
            /** @var Scalar $dim */
            $dim = $current->dim;
            array_unshift($keys, $dim);
            $current = $current->var;
        }
        if (count($keys) === 0) {
            return null;
        }
        if (count($keys) === 1) {
            return $keys[0];
        }
        return $this->createDotNotationString($keys);
    }
    /**
     * @param  array<Scalar>  $keys
     */
    private function createDotNotationString(array $keys): ?String_
    {
        $stringParts = [];
        foreach ($keys as $key) {
            if (!$key instanceof Scalar) {
                return null;
            }
            $constantValues = $this->getType($key)->getConstantScalarValues();
            if ($constantValues === []) {
                return null;
            }
            $value = $constantValues[0];
            if (!is_string($value) && !is_int($value)) {
                return null;
            }
            $stringParts[] = (string) $value;
        }
        return new String_(implode('.', $stringParts));
    }
    private function getRootVariable(ArrayDimFetch $arrayDimFetch): Expr
    {
        $current = $arrayDimFetch;
        while ($current instanceof ArrayDimFetch) {
            $current = $current->var;
        }
        return $current;
    }
}
