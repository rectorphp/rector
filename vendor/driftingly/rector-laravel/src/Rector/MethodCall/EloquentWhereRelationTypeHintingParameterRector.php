<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name\FullyQualified;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\QueryBuilderAnalyzer;
use RectorLaravel\Tests\Rector\MethodCall\EloquentWhereRelationTypeHintingParameterRector\EloquentWhereRelationTypeHintingParameterRectorTest;
/**
 * @see EloquentWhereRelationTypeHintingParameterRectorTest
 */
final class EloquentWhereRelationTypeHintingParameterRector extends AbstractRector
{
    /**
     * @readonly
     */
    private QueryBuilderAnalyzer $queryBuilderAnalyzer;
    /**
     * @var string[]
     */
    private const METHODS = ['whereHas', 'orWhereHas', 'whereDoesntHave', 'orWhereDoesntHave', 'whereHasMorph', 'orWhereHasMorph', 'whereDoesntHaveMorph', 'orWhereDoesntHaveMorph'];
    public function __construct(QueryBuilderAnalyzer $queryBuilderAnalyzer)
    {
        $this->queryBuilderAnalyzer = $queryBuilderAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add type hinting to where relation has methods e.g. `whereHas`, `orWhereHas`, `whereDoesntHave`, `orWhereDoesntHave`, `whereHasMorph`, `orWhereHasMorph`, `whereDoesntHaveMorph`, `orWhereDoesntHaveMorph`', [new CodeSample(<<<'CODE_SAMPLE'
User::whereHas('posts', function ($query) {
    $query->where('is_published', true);
});

$query->whereHas('posts', function ($query) {
    $query->where('is_published', true);
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
User::whereHas('posts', function (\Illuminate\Contracts\Database\Eloquent\Builder $query) {
    $query->where('is_published', true);
});

$query->whereHas('posts', function (\Illuminate\Contracts\Database\Eloquent\Builder $query) {
    $query->where('is_published', true);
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
        if ($this->isWhereRelationMethodWithClosureOrArrowFunction($node)) {
            return $this->changeClosureParamType($node);
        }
        return null;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function isWhereRelationMethodWithClosureOrArrowFunction($node): bool
    {
        if (!$this->expectedObjectTypeAndMethodCall($node)) {
            return \false;
        }
        $position = $this->getPosition($node);
        return ($node->getArgs()[$position]->value ?? null) instanceof Closure || ($node->getArgs()[$position]->value ?? null) instanceof ArrowFunction;
    }
    /**
     * @template TCall of MethodCall|StaticCall
     *
     * @param  \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall  $node
     * @return TCall|null
     */
    private function changeClosureParamType($node)
    {
        $position = $this->getPosition($node);
        /** @var ArrowFunction|Closure $closure */
        $closure = $node->getArgs()[$position]->value;
        if (!isset($closure->getParams()[0])) {
            return null;
        }
        $param = $closure->getParams()[0];
        if ($param->type !== null) {
            return null;
        }
        $param->type = new FullyQualified('Illuminate\Contracts\Database\Eloquent\Builder');
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function expectedObjectTypeAndMethodCall($node): bool
    {
        $found = \false;
        foreach (self::METHODS as $method) {
            if ($this->queryBuilderAnalyzer->isMatchingCall($node, $method)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function getPosition($node): int
    {
        // Morph methods have the closure in the 3rd position, others use the 2nd.
        return $this->isNames($node->name, ['whereHasMorph', 'orWhereHasMorph', 'whereDoesntHaveMorph', 'orWhereDoesntHaveMorph']) ? 2 : 1;
    }
}
