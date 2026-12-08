<?php

declare (strict_types=1);
namespace RectorLaravel\NodeAnalyzer;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\NodeTypeResolver;
final class LumenRouteRegisteringMethodAnalyzer
{
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    public function __construct(NodeTypeResolver $nodeTypeResolver, NodeNameResolver $nodeNameResolver)
    {
        $this->nodeTypeResolver = $nodeTypeResolver;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    public function isLumenRoutingClass(MethodCall $methodCall): bool
    {
        return $this->nodeTypeResolver->isObjectType($methodCall->var, new ObjectType('RectorPrefix202612\Laravel\Lumen\Routing\Router'));
    }
    /**
     * @param \PhpParser\Node\Expr|\PhpParser\Node\Identifier $name
     */
    public function isRoutesRegisterGroup($name): bool
    {
        return $this->nodeNameResolver->isName($name, 'group');
    }
    /**
     * @param \PhpParser\Node\Expr|\PhpParser\Node\Identifier $name
     */
    public function isRoutesRegisterRoute($name): bool
    {
        return $this->nodeNameResolver->isNames($name, ['delete', 'get', 'options', 'patch', 'post', 'put']);
    }
}
