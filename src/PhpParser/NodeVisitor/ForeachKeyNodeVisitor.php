<?php

declare (strict_types=1);
namespace Rector\PhpParser\NodeVisitor;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitorAbstract;
use Rector\Contract\PhpParser\NodeTypeDecoratingNodeVisitorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
/**
 * Decorates key variable used inside foreach with the iterated expression
 */
final class ForeachKeyNodeVisitor extends NodeVisitorAbstract implements NodeTypeDecoratingNodeVisitorInterface
{
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Foreach_::class];
    }
    public function enterNode(Node $node): ?Node
    {
        if (!$node instanceof Foreach_) {
            return null;
        }
        $keyVar = $node->keyVar;
        if (!$keyVar instanceof Variable || !is_string($keyVar->name)) {
            return null;
        }
        $variables = (new NodeFinder())->findInstanceOf($node->stmts, Variable::class);
        foreach ($variables as $variable) {
            if ($variable->name === $keyVar->name) {
                $variable->setAttribute(AttributeKey::FOREACH_KEY_ITERATED_EXPR, $node->expr);
            }
        }
        return null;
    }
}
