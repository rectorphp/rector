<?php

declare (strict_types=1);
namespace RectorLaravel\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
/**
 * The arguments of helpers such as abort_if() are evaluated even when the condition is false,
 * unlike the arguments of a call inside of an if statement.
 */
final class EagerArgumentAnalyzer
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @var array<class-string<Node>>
     */
    private const UNSAFE_NODES = [ArrayDimFetch::class, MethodCall::class, PropertyFetch::class, StaticCall::class, StaticPropertyFetch::class];
    /**
     * @var string[]
     */
    private const SAFE_FUNCTIONS = ['__', 'trans', 'trans_choice'];
    public function __construct(BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    public function hasUnsafeArgument(FuncCall $funcCall): bool
    {
        return $this->betterNodeFinder->findFirst($funcCall->args, \Closure::fromCallable([$this, 'isUnsafe'])) instanceof Node;
    }
    private function isUnsafe(Node $node): bool
    {
        if ($node instanceof FuncCall) {
            return !$this->nodeNameResolver->isNames($node, self::SAFE_FUNCTIONS);
        }
        return in_array(get_class($node), self::UNSAFE_NODES, \true);
    }
}
