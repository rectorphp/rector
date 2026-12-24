<?php

declare (strict_types=1);
namespace Rector\PhpParser\NodeVisitor;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\AssignOp\Coalesce as AssignOpCoalesce;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitorAbstract;
use Rector\Contract\PhpParser\NodeTypeDecoratingNodeVisitorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
/**
 * Marks closure/arrow function that is kept as a value, so the code that calls it can pass more args than it declares,
 * e.g. ['choice_label' => fn ($choice) => ucfirst($choice)]
 */
final class ClosureWithUnknownCallerNodeVisitor extends NodeVisitorAbstract implements NodeTypeDecoratingNodeVisitorInterface
{
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ArrayItem::class, ArrowFunction::class, AssignOpCoalesce::class, Coalesce::class, MatchArm::class, Return_::class, Ternary::class, Yield_::class];
    }
    public function enterNode(Node $node): ?Node
    {
        foreach ($this->resolveValueExprs($node) as $expr) {
            if ($expr instanceof Closure || $expr instanceof ArrowFunction) {
                $expr->setAttribute(AttributeKey::IS_CLOSURE_WITH_UNKNOWN_CALLER, \true);
            }
        }
        return null;
    }
    /**
     * @return array<Expr|null>
     */
    private function resolveValueExprs(Node $node): array
    {
        if ($node instanceof ArrayItem) {
            return [$node->value];
        }
        if ($node instanceof Ternary) {
            return [$node->if, $node->else];
        }
        if ($node instanceof Coalesce) {
            return [$node->left, $node->right];
        }
        if ($node instanceof AssignOpCoalesce || $node instanceof Return_ || $node instanceof ArrowFunction) {
            return [$node->expr];
        }
        if ($node instanceof Yield_) {
            return [$node->value];
        }
        if ($node instanceof MatchArm) {
            return [$node->body];
        }
        return [];
    }
}
