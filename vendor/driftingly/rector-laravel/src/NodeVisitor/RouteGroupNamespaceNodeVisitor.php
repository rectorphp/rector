<?php

declare (strict_types=1);
namespace RectorLaravel\NodeVisitor;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\NodeVisitorAbstract;
use Rector\Contract\PhpParser\DecoratingNodeVisitorInterface;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
use RectorLaravel\NodeFactory\RouterRegisterNodeAnalyzer;
/**
 * Passes the "namespace" of a route group down to the routes and groups registered inside it
 */
final class RouteGroupNamespaceNodeVisitor extends NodeVisitorAbstract implements DecoratingNodeVisitorInterface
{
    /**
     * @readonly
     */
    private RouterRegisterNodeAnalyzer $routerRegisterNodeAnalyzer;
    /**
     * @var string
     */
    public const GROUP_NAMESPACE = 'laravel_route_group_namespace';
    public function __construct(RouterRegisterNodeAnalyzer $routerRegisterNodeAnalyzer)
    {
        $this->routerRegisterNodeAnalyzer = $routerRegisterNodeAnalyzer;
    }
    /**
     * @return null
     */
    public function enterNode(Node $node)
    {
        if (!$node instanceof MethodCall && !$node instanceof StaticCall) {
            return null;
        }
        if (!$this->routerRegisterNodeAnalyzer->isGroup($node->name)) {
            return null;
        }
        if (!isset($node->args[1]) || !$node->args[1] instanceof Arg) {
            return null;
        }
        $namespace = $this->routerRegisterNodeAnalyzer->getGroupNamespace($node);
        $groupNamespace = $node->getAttribute(self::GROUP_NAMESPACE);
        // if the route is in a namespace but can't be resolved to a value, don't continue
        if (!is_string($groupNamespace) && !is_null($groupNamespace)) {
            return null;
        }
        if (is_string($groupNamespace)) {
            $namespace = $groupNamespace . '\\' . $namespace;
        }
        SimpleCallableNodeTraverser::traverseNodesWithCallable($node->args[1]->value, function (Node $subNode) use ($namespace) {
            if (!$subNode instanceof MethodCall && !$subNode instanceof StaticCall) {
                return null;
            }
            if ($this->routerRegisterNodeAnalyzer->isRegisterMethodStaticCall($subNode) || $this->routerRegisterNodeAnalyzer->isGroup($subNode->name)) {
                $subNode->setAttribute(self::GROUP_NAMESPACE, $namespace);
            }
            return null;
        });
        return null;
    }
}
