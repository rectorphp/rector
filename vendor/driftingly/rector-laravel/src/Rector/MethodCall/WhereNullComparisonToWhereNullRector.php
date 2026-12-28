<?php

namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\WhereNullComparisonToWhereNullRector\WhereNullComparisonToWhereNullRectorTest;
/**
 * @see WhereNullComparisonToWhereNullRectorTest
 */
final class WhereNullComparisonToWhereNullRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Convert to where comparison to whereNull method call', [new CodeSample(<<<'CODE_SAMPLE'
$query->where('foo', null);
$query->where('foo', '=', null);
$query->where('foo');
$query->where('foo', '!=', null);
$query->where('foo', '<>', null);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$query->whereNull('foo');
$query->whereNull('foo');
$query->whereNull('foo');
$query->whereNotNull('foo');
$query->whereNotNull('foo');
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param  MethodCall  $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        $replacementMethod = 'whereNull';
        if ($node->isFirstClassCallable()) {
            return null;
        }
        if (!$node->name instanceof Identifier || !$this->isName($node->name, 'where')) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Illuminate\Contracts\Database\Query\Builder'))) {
            return null;
        }
        $args = $node->args;
        $type = null;
        if (count($args) === 1) {
            if (!$args[0] instanceof Arg || !$this->getType($args[0]->value)->isString()->yes()) {
                return null;
            }
            return $this->nodeFactory->createMethodCall($node->var, 'whereNull', [$args[0]]);
        }
        if (count($args) === 2 && $args[1] instanceof Arg) {
            $type = $this->getType($args[1]->value);
        }
        if (count($args) === 3 && $args[2] instanceof Arg && $args[1] instanceof Arg) {
            switch ($this->getType($args[1]->value)->getConstantScalarValues()) {
                case ['=']:
                case ['<=>']:
                    $replacementMethod = 'whereNull';
                    break;
                case ['!=']:
                case ['<>']:
                    $replacementMethod = 'whereNotNull';
                    break;
                default:
                    $replacementMethod = null;
                    break;
            }
            // any other operator, or one only known at runtime, is not safe to change
            if ($replacementMethod === null) {
                return null;
            }
            $type = $this->getType($args[2]->value);
        }
        if (!$type instanceof Type) {
            return null;
        }
        if (!$type->isNull()->yes()) {
            return null;
        }
        return $this->nodeFactory->createMethodCall($node->var, $replacementMethod, [$args[0]]);
    }
}
