<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\ModelAnalyzer;
use RectorLaravel\NodeAnalyzer\QueryBuilderAnalyzer;
use RectorLaravel\Tests\Rector\MethodCall\EloquentWhereIdToWhereKeyRector\EloquentWhereIdToWhereKeyRectorTest;
/**
 * @see EloquentWhereIdToWhereKeyRectorTest
 */
final class EloquentWhereIdToWhereKeyRector extends AbstractRector
{
    /**
     * @readonly
     */
    private QueryBuilderAnalyzer $queryBuilderAnalyzer;
    /**
     * @readonly
     */
    private ModelAnalyzer $modelAnalyzer;
    public function __construct(QueryBuilderAnalyzer $queryBuilderAnalyzer, ModelAnalyzer $modelAnalyzer)
    {
        $this->queryBuilderAnalyzer = $queryBuilderAnalyzer;
        $this->modelAnalyzer = $modelAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Refactor model calls to the primary key, including `whereIn` and `whereNotIn`, using the `whereKey` and `whereKeyNot` methods', [new CodeSample(<<<'CODE_SAMPLE'
public function run(User $user): void
{
    User::where('id', '=', $user->id)->get();
    User::where('id', $user->id)->get();
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
public function run(User $user): void
{
    User::whereKey($user)->get();
    User::whereKey($user)->get();
}
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
public function run(User $user): void
{
    User::where('id', '!=', $user->id)->get();
    User::whereNot('id', $user->id)->get();
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
public function run(User $user): void
{
    User::whereKeyNot($user)->get();
    User::whereKeyNot($user)->get();
}
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
User::whereIn('id', [1, 2, 3])->get();
User::whereNotIn('id', [1, 2, 3])->get();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
User::whereKey([1, 2, 3])->get();
User::whereKeyNot([1, 2, 3])->get();
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, StaticCall::class];
    }
    /**
     * @param  MethodCall|StaticCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node instanceof MethodCall && !$node instanceof StaticCall) {
            return null;
        }
        if ($node->isFirstClassCallable()) {
            return null;
        }
        if ($this->queryBuilderAnalyzer->isMatchingCall($node, 'whereIn')) {
            return $this->refactorWhereIn($node, 'whereKey');
        }
        if ($this->queryBuilderAnalyzer->isMatchingCall($node, 'whereNotIn')) {
            return $this->refactorWhereIn($node, 'whereKeyNot');
        }
        $isWhere = $this->queryBuilderAnalyzer->isMatchingCall($node, 'where');
        $isWhereNot = $this->queryBuilderAnalyzer->isMatchingCall($node, 'whereNot');
        if (!$isWhere && !$isWhereNot) {
            return null;
        }
        $args = $node->getArgs();
        if (count($args) === 2) {
            $operator = $isWhereNot ? '!=' : '=';
            $valueArg = $args[1];
        } elseif (count($args) === 3 && $isWhere) {
            if (!$args[1]->value instanceof String_) {
                return null;
            }
            $operator = $args[1]->value->value;
            $valueArg = $args[2];
        } else {
            return null;
        }
        if (!in_array($operator, ['=', '!='], \true)) {
            return null;
        }
        if (!$args[0]->value instanceof String_ || !$valueArg->value instanceof PropertyFetch) {
            return null;
        }
        $primaryKey = $this->resolvePrimaryKey($node);
        if ($primaryKey === null || $args[0]->value->value !== $primaryKey) {
            return null;
        }
        $propertyFetch = $valueArg->value;
        if (!$this->isName($propertyFetch->name, $primaryKey)) {
            return null;
        }
        // whereKey() extracts the key only from a model with the same primary key
        $isModelWithSameKey = $this->resolveModelPrimaryKey($this->getType($propertyFetch->var)) === $primaryKey;
        $node->name = new Identifier($operator === '=' ? 'whereKey' : 'whereKeyNot');
        $node->args = [new Arg($isModelWithSameKey ? $propertyFetch->var : $propertyFetch)];
        return $node;
    }
    /**
     * @template TCall of MethodCall|StaticCall
     *
     * @param  \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall  $node
     * @return TCall|null
     */
    private function refactorWhereIn($node, string $newMethodName)
    {
        $args = $node->getArgs();
        if (count($args) !== 2 || !$args[0]->value instanceof String_) {
            return null;
        }
        // whereKey() only handles arrays and Arrayable, not closures or subqueries
        $valueType = $this->getType($args[1]->value);
        if (!$valueType->isArray()->yes() && !(new ObjectType('Illuminate\Contracts\Support\Arrayable'))->isSuperTypeOf($valueType)->yes()) {
            return null;
        }
        $primaryKey = $this->resolvePrimaryKey($node);
        if ($primaryKey === null || $args[0]->value->value !== $primaryKey) {
            return null;
        }
        $node->name = new Identifier($newMethodName);
        $node->args = [$args[1]];
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function resolvePrimaryKey($node): ?string
    {
        if ($node instanceof StaticCall) {
            return $this->resolveModelPrimaryKey($this->getType($node->class));
        }
        // the base query builder has no whereKey(), it would become a dynamic where on a "key" column
        if (!$this->isObjectType($node->var, new ObjectType('Illuminate\Database\Eloquent\Builder'))) {
            return null;
        }
        $primaryKey = $this->resolveModelPrimaryKey($this->getType($node->var)->getTemplateType('Illuminate\Database\Eloquent\Builder', 'TModel'));
        if ($primaryKey !== null) {
            return $primaryKey;
        }
        // generics can be lost on chained calls, so fall back to the model the chain starts from
        $rootCall = $node->var;
        while ($rootCall instanceof MethodCall) {
            $rootCall = $rootCall->var;
        }
        if (!$rootCall instanceof StaticCall) {
            return null;
        }
        return $this->resolveModelPrimaryKey($this->getType($rootCall->class));
    }
    private function resolveModelPrimaryKey(Type $type): ?string
    {
        $classNames = $type->getObjectClassNames();
        if (count($classNames) !== 1) {
            return null;
        }
        $modelType = new ObjectType($classNames[0]);
        if (!$modelType->isInstanceOf('Illuminate\Database\Eloquent\Model')->yes()) {
            return null;
        }
        return $this->modelAnalyzer->getPrimaryKey($modelType);
    }
}
