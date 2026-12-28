<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\NodeFactory;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Comparing\NodeComparator;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\NodeFactory;
use Rector\PhpParser\Node\Value\ValueResolver;
final class FromBinaryAndAssertExpressionsFactory
{
    /**
     * @readonly
     */
    private NodeFactory $nodeFactory;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private NodeComparator $nodeComparator;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(NodeFactory $nodeFactory, NodeNameResolver $nodeNameResolver, ExprAnalyzer $exprAnalyzer, NodeComparator $nodeComparator, BetterNodeFinder $betterNodeFinder, ValueResolver $valueResolver)
    {
        $this->nodeFactory = $nodeFactory;
        $this->nodeNameResolver = $nodeNameResolver;
        $this->exprAnalyzer = $exprAnalyzer;
        $this->nodeComparator = $nodeComparator;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->valueResolver = $valueResolver;
    }
    /**
     * @param Expr[] $exprs
     * @param string[] $outerVariableNames
     * @return Stmt[]
     */
    public function create(array $exprs, bool $isStaticClosure = \false, array $outerVariableNames = []): array
    {
        $assertMethodCalls = [];
        $notNullExprs = $this->resolveNotNullExprs($exprs);
        foreach ($exprs as $expr) {
            // implicit bool compare
            if ($expr instanceof MethodCall) {
                $assertMethodCalls[] = $this->createAssertMethodCall($isStaticClosure, 'assertTrue', [$expr]);
                continue;
            }
            if ($expr instanceof FuncCall && $this->nodeNameResolver->isName($expr, 'array_key_exists')) {
                $variableExpr = $expr->getArgs()[1]->value;
                $dimExpr = $expr->getArgs()[0]->value;
                $assertMethodCalls[] = $this->createAssertMethodCall($isStaticClosure, 'assertArrayHasKey', [$dimExpr, $variableExpr]);
                continue;
            }
            if ($expr instanceof Isset_) {
                $issetAssertMethodCalls = [];
                foreach ($expr->vars as $issetVariable) {
                    if ($issetVariable instanceof ArrayDimFetch && $issetVariable->dim instanceof Expr) {
                        $issetAssertMethodCalls[] = $this->createAssertMethodCall($isStaticClosure, 'assertArrayHasKey', [$issetVariable->dim, $issetVariable->var]);
                        // another check already proves the value is not null
                        if ($this->nodeComparator->isNodeEqual($issetVariable, $notNullExprs)) {
                            continue;
                        }
                        // isset() is false for a null value, assertArrayHasKey() is not
                        $issetAssertMethodCalls[] = $this->createAssertMethodCall($isStaticClosure, 'assertNotNull', [$issetVariable]);
                    } else {
                        // not supported yet
                        return [];
                    }
                }
                // reversed with the rest below
                $assertMethodCalls = array_merge($assertMethodCalls, array_reverse($issetAssertMethodCalls));
                continue;
            }
            if ($expr instanceof Instanceof_) {
                if ($expr->class instanceof FullyQualified) {
                    $classNameExpr = new ClassConstFetch(new FullyQualified($expr->class->name), 'class');
                } elseif ($expr->class instanceof Name) {
                    $classNameExpr = new ClassConstFetch(new Name($expr->class->name), 'class');
                } else {
                    $classNameExpr = $expr->class;
                }
                $assertMethodCalls[] = $this->createAssertMethodCall($isStaticClosure, 'assertInstanceOf', [$classNameExpr, $expr->expr]);
                continue;
            }
            if ($expr instanceof Identical || $expr instanceof Equal) {
                if ($expr->left instanceof FuncCall && $this->nodeNameResolver->isName($expr->left, 'count')) {
                    if ($expr->right instanceof Int_) {
                        $countedExpr = $expr->left->getArgs()[0]->value;
                        // create assertCount()
                        $assertMethodCalls[] = $this->createAssertMethodCall($isStaticClosure, 'assertCount', [$expr->right, $countedExpr]);
                        continue;
                    }
                    // unclear, fallback to no change
                    return [];
                }
                // create assertSame(), with yoda literal or outer variable on the left as expected value
                $isYoda = $this->isExpectedExpr($expr->left, $outerVariableNames) && !$this->isExpectedExpr($expr->right, $outerVariableNames);
                $assertMethodCalls[] = $this->createAssertMethodCall($isStaticClosure, $expr instanceof Identical ? 'assertSame' : 'assertEquals', $isYoda ? [$expr->left, $expr->right] : [$expr->right, $expr->left]);
            } else {
                // not supported expr
                return [];
            }
        }
        if ($assertMethodCalls === []) {
            return [];
        }
        // to keep order from binary
        $assertMethodCalls = array_reverse($assertMethodCalls);
        $stmts = [];
        foreach ($assertMethodCalls as $assertMethodCall) {
            $stmts[] = new Expression($assertMethodCall);
        }
        return $stmts;
    }
    /**
     * @param string[] $outerVariableNames
     */
    private function isExpectedExpr(Expr $expr, array $outerVariableNames): bool
    {
        if (!$this->exprAnalyzer->isDynamicExpr($expr)) {
            return \true;
        }
        /** @var Variable[] $variables */
        $variables = $this->betterNodeFinder->findInstanceOf($expr, Variable::class);
        return $variables !== [] && array_all($variables, fn(Variable $variable): bool => $this->nodeNameResolver->isNames($variable, $outerVariableNames));
    }
    /**
     * Values checked to be an instance of a class, or identical to a literal
     *
     * @param Expr[] $exprs
     * @return Expr[]
     */
    private function resolveNotNullExprs(array $exprs): array
    {
        $notNullExprs = [];
        foreach ($exprs as $expr) {
            if ($expr instanceof Instanceof_) {
                $notNullExprs[] = $expr->expr;
            }
            if (!$expr instanceof Identical) {
                continue;
            }
            if ($this->isNotNullLiteral($expr->right)) {
                $notNullExprs[] = $expr->left;
            } elseif ($this->isNotNullLiteral($expr->left)) {
                $notNullExprs[] = $expr->right;
            }
        }
        return $notNullExprs;
    }
    private function isNotNullLiteral(Expr $expr): bool
    {
        return $expr instanceof Scalar || $expr instanceof Array_ || $this->valueResolver->isTrueOrFalse($expr);
    }
    /**
     * @param Expr[] $args
     * @return \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall
     */
    private function createAssertMethodCall(bool $isStaticClosure, string $method, array $args)
    {
        if ($isStaticClosure) {
            return new StaticCall(new Name('self'), $method, $this->nodeFactory->createArgs($args));
        }
        return $this->nodeFactory->createMethodCall('this', $method, $args);
    }
}
