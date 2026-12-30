<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitor;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\ClassMethod\MiddlewareResponseHeaderToHeadersSetRector\MiddlewareResponseHeaderToHeadersSetRectorTest;
/**
 * @see https://github.com/laravel/passport/pull/1734
 * @see MiddlewareResponseHeaderToHeadersSetRectorTest
 */
final class MiddlewareResponseHeaderToHeadersSetRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/passport', '>=13.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace header() on the response of $next() in a middleware with headers->set(), as Passport routes return a Symfony response that has no header() method', [new CodeSample(<<<'CODE_SAMPLE'
public function handle($request, Closure $next)
{
    return $next($request)->header('X-Frame-Options', 'DENY');
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
public function handle($request, Closure $next)
{
    $response = $next($request);
    $response->headers->set('X-Frame-Options', 'DENY');
    return $response;
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ClassMethod::class];
    }
    /**
     * @param  ClassMethod  $node
     */
    public function refactor(Node $node): ?ClassMethod
    {
        if ($node->stmts === null || !$this->isName($node, 'handle')) {
            return null;
        }
        $nextName = $this->matchNextName($node);
        if ($nextName === null) {
            return null;
        }
        $responseNames = $this->resolveResponseNames($node, $nextName);
        $isResponseNameFree = $this->findVariables($node, 'response') === [];
        $hasChanged = \false;
        $this->traverseNodesWithCallable($node, function (Node $subNode) use ($node, $nextName, $responseNames, $isResponseNameFree, &$hasChanged) {
            if ($subNode === $node) {
                return null;
            }
            if ($subNode instanceof FunctionLike || $subNode instanceof Class_) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (!$subNode instanceof Expression && !$subNode instanceof Return_) {
                return null;
            }
            $newStmts = $this->refactorStmt($subNode, $nextName, $responseNames, $isResponseNameFree);
            if ($newStmts === []) {
                return null;
            }
            $this->mirrorComments($newStmts[0], $subNode);
            $hasChanged = \true;
            return $newStmts;
        });
        return $hasChanged ? $node : null;
    }
    /**
     * @param  string[]  $responseNames
     * @return Stmt[]
     * @param \PhpParser\Node\Stmt\Expression|\PhpParser\Node\Stmt\Return_ $stmt
     */
    private function refactorStmt($stmt, string $nextName, array $responseNames, bool $isResponseNameFree): array
    {
        $response = $stmt->expr;
        $headerStmts = [];
        while ($response instanceof MethodCall && $this->isName($response->name, 'header') && !$response->isFirstClassCallable()) {
            $headerStmts[] = $response->getArgs();
            $response = $response->var;
        }
        if ($headerStmts === []) {
            return [];
        }
        $newStmts = [];
        if ($response instanceof FuncCall && $this->isName($response->name, $nextName)) {
            if (!$stmt instanceof Return_ || !$isResponseNameFree) {
                return [];
            }
            $newStmts[] = new Expression(new Assign(new Variable('response'), $response));
            $response = new Variable('response');
        } elseif (!$response instanceof Variable || !$this->isNames($response, $responseNames)) {
            return [];
        }
        foreach (array_reverse($headerStmts) as $args) {
            $newStmts[] = $this->createHeadersSet($response, $args);
        }
        if ($stmt instanceof Return_) {
            $newStmts[] = new Return_($response);
        }
        return $newStmts;
    }
    /**
     * @param  Arg[]  $args
     */
    private function createHeadersSet(Expr $response, array $args): Expression
    {
        return new Expression(new MethodCall(new PropertyFetch($response, 'headers'), 'set', $args));
    }
    private function matchNextName(ClassMethod $classMethod): ?string
    {
        $nextParam = $classMethod->params[1] ?? null;
        if ((($nullsafeVariable1 = $nextParam) ? $nullsafeVariable1->type : null) === null || !$this->isName($nextParam->type, 'Closure')) {
            return null;
        }
        return $this->getName($nextParam);
    }
    /**
     * Variables with the response of $next() and nothing else
     *
     * @return string[]
     */
    private function resolveResponseNames(ClassMethod $classMethod, string $nextName): array
    {
        $isResponseByName = [];
        foreach ($this->betterNodeFinder->findInstancesOfScoped((array) $classMethod->stmts, Assign::class) as $assign) {
            $variableName = $assign->var instanceof Variable ? $this->getName($assign->var) : null;
            if ($variableName === null) {
                continue;
            }
            $isResponse = $assign->expr instanceof FuncCall && $this->isName($assign->expr->name, $nextName);
            $isResponseByName[$variableName] = $isResponse && ($isResponseByName[$variableName] ?? \true);
        }
        return array_keys(array_filter($isResponseByName));
    }
    /**
     * @return Node[]
     */
    private function findVariables(ClassMethod $classMethod, string $name): array
    {
        return $this->betterNodeFinder->find(array_merge($classMethod->params, (array) $classMethod->stmts), fn(Node $node): bool => $node instanceof Variable && $this->isName($node, $name));
    }
}
