<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\QueryBuilderAnalyzer;
use RectorLaravel\Tests\Rector\MethodCall\EloquentWhereTypeHintClosureParameterRector\EloquentWhereTypeHintClosureParameterRectorTest;
/**
 * @see EloquentWhereTypeHintClosureParameterRectorTest
 */
final class EloquentWhereTypeHintClosureParameterRector extends AbstractRector
{
    /**
     * @readonly
     */
    private QueryBuilderAnalyzer $queryBuilderAnalyzer;
    public function __construct(QueryBuilderAnalyzer $queryBuilderAnalyzer)
    {
        $this->queryBuilderAnalyzer = $queryBuilderAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change typehint of closure parameter in where method of Eloquent or Query Builder', [new CodeSample(<<<'CODE_SAMPLE'
/** @var \Illuminate\Contracts\Database\Query\Builder $query */
$query->where(function ($query) {
    $query->where('id', 1);
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
/** @var \Illuminate\Contracts\Database\Query\Builder $query */
$query->where(function (\Illuminate\Contracts\Database\Query\Builder $query) {
    $query->where('id', 1);
});
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
/** @var \Illuminate\Contracts\Database\Eloquent\Builder $query */
$query->where(function ($query) {
    $query->where('id', 1);
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
/** @var \Illuminate\Contracts\Database\Eloquent\Builder $query */
$query->where(function (\Illuminate\Contracts\Database\Eloquent\Builder $query) {
    $query->where('id', 1);
});
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [MethodCall::class, StaticCall::class];
    }
    /**
     * @param  MethodCall|StaticCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($this->isWhereMethodWithClosureOrArrowFunction($node)) {
            return $this->changeClosureParamType($node);
        }
        return null;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function isWhereMethodWithClosureOrArrowFunction($node): bool
    {
        if (!$this->expectedObjectTypeAndMethodCall($node)) {
            return \false;
        }
        return ($node->getArgs()[0]->value ?? null) instanceof Closure || ($node->getArgs()[0]->value ?? null) instanceof ArrowFunction;
    }
    /**
     * @template TCall of MethodCall|StaticCall
     *
     * @param  \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall  $node
     * @return TCall|null
     */
    private function changeClosureParamType($node)
    {
        /** @var ArrowFunction|Closure $closure */
        $closure = $node->getArgs()[0]->value;
        if (!isset($closure->getParams()[0])) {
            return null;
        }
        $param = $closure->getParams()[0];
        if ($param->type !== null) {
            return null;
        }
        $classOrVar = $node instanceof MethodCall ? $node->var : $node->class;
        $isEloquent = $this->isObjectType($classOrVar, new ObjectType('Illuminate\Database\Eloquent\Model')) || $this->isObjectType($classOrVar, new ObjectType('Illuminate\Contracts\Database\Eloquent\Builder'));
        $type = $isEloquent ? 'Illuminate\Contracts\Database\Eloquent\Builder' : 'Illuminate\Contracts\Database\Query\Builder';
        $param->type = new FullyQualified($type);
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function expectedObjectTypeAndMethodCall($node): bool
    {
        return $this->queryBuilderAnalyzer->isMatchingCall($node, 'where') || $this->queryBuilderAnalyzer->isMatchingCall($node, 'orWhere');
    }
}
