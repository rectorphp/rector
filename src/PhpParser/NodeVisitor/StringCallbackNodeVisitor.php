<?php

declare (strict_types=1);
namespace Rector\PhpParser\NodeVisitor;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\NodeVisitorAbstract;
use Rector\Contract\PhpParser\NodeTypeDecoratingNodeVisitorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
/**
 * Marks arrow function passed as preg_replace_callback() or preg_replace_callback_array() callback, that must return string
 */
final class StringCallbackNodeVisitor extends NodeVisitorAbstract implements NodeTypeDecoratingNodeVisitorInterface
{
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [FuncCall::class];
    }
    public function enterNode(Node $node): ?Node
    {
        if (!$node instanceof FuncCall || !$node->name instanceof Name || $node->isFirstClassCallable()) {
            return null;
        }
        if (!in_array($node->name->toLowerString(), ['preg_replace_callback', 'preg_replace_callback_array'], \true)) {
            return null;
        }
        foreach ($node->getArgs() as $arg) {
            $values = $arg->value instanceof Array_ ? array_column($arg->value->items, 'value') : [$arg->value];
            foreach ($values as $value) {
                if ($value instanceof ArrowFunction) {
                    $value->setAttribute(AttributeKey::IS_STRING_CALLBACK, \true);
                }
            }
        }
        return null;
    }
}
