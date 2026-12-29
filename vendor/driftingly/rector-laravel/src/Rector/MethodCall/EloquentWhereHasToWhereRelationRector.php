<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Token;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\QueryBuilderAnalyzer;
use RectorLaravel\Tests\Rector\MethodCall\EloquentWhereHasToWhereRelationRector\EloquentWhereHasToWhereRelationRectorTest;
/**
 * @changelog https://github.com/laravel/framework/pull/62805
 * @changelog https://github.com/laravel/framework/pull/62883
 *
 * @see EloquentWhereHasToWhereRelationRectorTest
 */
final class EloquentWhereHasToWhereRelationRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private QueryBuilderAnalyzer $queryBuilderAnalyzer;
    /**
     * @var array<string, string>
     */
    private const RELATION_METHODS = ['orWhereDoesntHave' => 'orWhereDoesntHaveRelation', 'orWhereHas' => 'orWhereRelation', 'whereDoesntHave' => 'whereDoesntHaveRelation', 'whereHas' => 'whereRelation'];
    public function __construct(BetterNodeFinder $betterNodeFinder, QueryBuilderAnalyzer $queryBuilderAnalyzer)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->queryBuilderAnalyzer = $queryBuilderAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace a relation closure that holds one simple `where()` with `whereRelation()`, `orWhereRelation()`, `whereDoesntHaveRelation()` or `orWhereDoesntHaveRelation()`', [new CodeSample(<<<'CODE_SAMPLE'
User::whereHas('posts', fn ($query) => $query->where('published', true))->get();

User::whereDoesntHave('posts', function ($query) use ($date) {
    $query->where('created_at', '>', $date);
})->get();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
User::whereRelation('posts', 'published', true)->get();

User::whereDoesntHaveRelation('posts', 'created_at', '>', $date)->get();
CODE_SAMPLE
)]);
    }
    /**
     * Older versions use an operator-like value of the two-argument form, such as "<>", as the operator.
     */
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=12.77 <13.0 || >=13.46');
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, NullsafeMethodCall::class, StaticCall::class];
    }
    /**
     * @param  MethodCall|NullsafeMethodCall|StaticCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->isFirstClassCallable() || !$node->name instanceof Identifier) {
            return null;
        }
        // another rule created or renamed this call, so it has no tokens to check until the next pass
        if ($node->getEndTokenPos() < 0 || $node->name->getEndTokenPos() < 0) {
            return null;
        }
        $relationMethod = self::RELATION_METHODS[$node->name->toString()] ?? null;
        if ($relationMethod === null || !$this->isEloquentCall($node, $node->name->toString())) {
            return null;
        }
        $args = $node->getArgs();
        if (count($args) !== 2 || !$this->arePositionalArgs($args)) {
            return null;
        }
        $whereArgs = $this->matchSimpleWhereArgs($args[1]->value);
        if ($whereArgs === null || $this->hasCommentInArgs($node, $node->name)) {
            return null;
        }
        $relationArg = $this->createSingleLineFirstArg($node, $node->name, $args[0]);
        $node->name = new Identifier($relationMethod);
        $node->args = array_merge([$relationArg], $whereArgs);
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\NullsafeMethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function isEloquentCall($node, string $methodName): bool
    {
        if ($node instanceof StaticCall) {
            return $this->queryBuilderAnalyzer->isMatchingCall($node, $methodName);
        }
        // the base query builder has no relation methods
        if ($this->isObjectType($node->var, new ObjectType('Illuminate\Contracts\Database\Eloquent\Builder'))) {
            return \true;
        }
        // a model instance forwards the call to its builder, the same way as a static call
        return $this->queryBuilderAnalyzer->isProxyCall(new StaticCall($node->var, $methodName));
    }
    /**
     * @return Arg[]|null
     */
    private function matchSimpleWhereArgs(Expr $callback): ?array
    {
        if (!$callback instanceof Closure && !$callback instanceof ArrowFunction) {
            return null;
        }
        if (count($callback->params) !== 1 || $callback->params[0]->variadic) {
            return null;
        }
        $queryName = $this->getName($callback->params[0]->var);
        $whereCall = $this->matchOnlyExpr($callback);
        if ($queryName === null || !$whereCall instanceof MethodCall || $whereCall->isFirstClassCallable() || !$whereCall->var instanceof Variable || !$this->isName($whereCall->var, $queryName) || !$this->isName($whereCall->name, 'where')) {
            return null;
        }
        $whereArgs = $whereCall->getArgs();
        if (!in_array(count($whereArgs), [2, 3], \true) || !$this->arePositionalArgs($whereArgs) || !$whereArgs[0]->value instanceof String_) {
            return null;
        }
        $usesQuery = $this->betterNodeFinder->findFirst($whereArgs, fn(Node $node): bool => $node instanceof Variable && $this->isName($node, $queryName)) instanceof Node;
        if ($usesQuery || array_any($whereArgs, fn(Arg $arg): bool => $this->isArrayOrSubQuery($arg->value))) {
            return null;
        }
        return $whereArgs;
    }
    /**
     * @param \PhpParser\Node\Expr\ArrowFunction|\PhpParser\Node\Expr\Closure $callback
     */
    private function matchOnlyExpr($callback): ?Expr
    {
        if ($callback instanceof ArrowFunction) {
            return $callback->expr;
        }
        if (count($callback->stmts) !== 1 || array_any($callback->uses, static fn(ClosureUse $closureUse): bool => $closureUse->byRef)) {
            return null;
        }
        $stmt = $callback->stmts[0];
        return $stmt instanceof Expression || $stmt instanceof Return_ ? $stmt->expr : null;
    }
    /**
     * @param  Arg[]  $args
     */
    private function arePositionalArgs(array $args): bool
    {
        $found = \true;
        foreach ($args as $arg) {
            if (!(!$arg->unpack && !$arg->name instanceof Identifier)) {
                $found = \false;
                break;
            }
        }
        return $found;
    }
    private function isArrayOrSubQuery(Expr $expr): bool
    {
        $type = $this->getType($expr);
        return $type->isArray()->yes() || (new ObjectType('Closure'))->isSuperTypeOf($type)->yes() || (new ObjectType('Illuminate\Contracts\Database\Query\Builder'))->isSuperTypeOf($type)->yes();
    }
    /**
     * Tokens also reveal comments that php-parser attaches to no node. Ignorable tokens are comments and whitespace.
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\NullsafeMethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function hasCommentInArgs($node, Identifier $methodName): bool
    {
        $argsTokens = array_slice($this->getFile()->getOldTokens(), $methodName->getEndTokenPos(), $node->getEndTokenPos() - $methodName->getEndTokenPos());
        $found = \false;
        foreach ($argsTokens as $token) {
            if ($token->isIgnorable() && trim($token->text) !== '') {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * The printer takes the newlines inside the closure for a multi-line argument list and puts each new argument on
     * its own line. One original argument that spans the whole list avoids that, and keeps the chain formatting.
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\NullsafeMethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function createSingleLineFirstArg($node, Identifier $methodName, Arg $firstArg): Arg
    {
        $originalCall = $node->getAttribute(AttributeKey::ORIGINAL_NODE);
        if (!$originalCall instanceof MethodCall && !$originalCall instanceof NullsafeMethodCall && !$originalCall instanceof StaticCall) {
            return $firstArg;
        }
        $oldTokens = $this->getFile()->getOldTokens();
        $openParenthesisPos = $methodName->getEndTokenPos() + 1;
        while (!$oldTokens[$openParenthesisPos]->is('(')) {
            $openParenthesisPos++;
        }
        $argsRange = ['startTokenPos' => $openParenthesisPos + 1, 'endTokenPos' => $node->getEndTokenPos() - 1];
        $originalArg = new Arg(new String_('', $argsRange), \false, \false, $argsRange);
        $originalCall->args = [$originalArg];
        return new Arg($firstArg->value, \false, \false, [AttributeKey::ORIGINAL_NODE => $originalArg]);
    }
}
