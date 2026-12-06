<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\NodeFactory;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Node\NodeFactory;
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
    public function __construct(NodeFactory $nodeFactory, NodeNameResolver $nodeNameResolver, ExprAnalyzer $exprAnalyzer)
    {
        $this->nodeFactory = $nodeFactory;
        $this->nodeNameResolver = $nodeNameResolver;
        $this->exprAnalyzer = $exprAnalyzer;
    }
    /**
     * @param Expr[] $exprs
     * @return Stmt[]
     */
    public function create(array $exprs, bool $isStaticClosure = \false): array
    {
        $assertMethodCalls = [];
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
                // create assertSame(), with yoda literal on the left as expected value
                $isYoda = !$this->exprAnalyzer->isDynamicExpr($expr->left) && $this->exprAnalyzer->isDynamicExpr($expr->right);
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
