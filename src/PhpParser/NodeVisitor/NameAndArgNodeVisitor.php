<?php

declare (strict_types=1);
namespace Rector\PhpParser\NodeVisitor;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeVisitorAbstract;
use Rector\Contract\PhpParser\NodeTypeDecoratingNodeVisitorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
/**
 * Marks call/name context attributes on the name or class node, plus the func-call name on its
 * arg values and the text passed to __(), so later rules can tell how a name is used
 * without re-resolving the parent.
 */
final class NameAndArgNodeVisitor extends NodeVisitorAbstract implements NodeTypeDecoratingNodeVisitorInterface
{
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ClassConstFetch::class, ConstFetch::class, FuncCall::class, MethodCall::class, New_::class, NullsafeMethodCall::class, StaticCall::class];
    }
    public function enterNode(Node $node): ?Node
    {
        if ($node instanceof FuncCall || $node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall) {
            $this->markTranslatedText($node);
        }
        if ($node instanceof FuncCall && $node->name instanceof Name) {
            $node->name->setAttribute(AttributeKey::IS_FUNCCALL_NAME, \true);
            if (!$node->isPartialFunctionApplication()) {
                $funcCallName = $node->name->toString();
                foreach ($node->getArgs() as $arg) {
                    $arg->value->setAttribute(AttributeKey::FROM_FUNC_CALL_NAME, $funcCallName);
                }
            }
            return null;
        }
        if ($node instanceof ConstFetch) {
            $node->name->setAttribute(AttributeKey::IS_CONSTFETCH_NAME, \true);
            return null;
        }
        if ($node instanceof New_ && $node->class instanceof Name) {
            $node->class->setAttribute(AttributeKey::IS_NEW_INSTANCE_NAME, \true);
            return null;
        }
        if ($node instanceof StaticCall && $node->class instanceof Name) {
            $node->class->setAttribute(AttributeKey::IS_STATICCALL_CLASS_NAME, \true);
            return null;
        }
        // pass value metadata to class node
        if ($node instanceof ClassConstFetch && $node->name instanceof Identifier) {
            $node->class->setAttribute(AttributeKey::CLASS_CONST_FETCH_NAME, $node->name->toString());
        }
        return null;
    }
    /**
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\NullsafeMethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function markTranslatedText($call): void
    {
        if (!$call->name instanceof Name && !$call->name instanceof Identifier) {
            return;
        }
        if ($call->name->toString() !== '__') {
            return;
        }
        $firstArg = $call->args[0] ?? null;
        if ($firstArg instanceof Arg) {
            $this->markJoinedStrings($firstArg->value);
        }
    }
    private function markJoinedStrings(Expr $expr): void
    {
        if ($expr instanceof String_) {
            $expr->setAttribute(AttributeKey::IS_TRANSLATED_TEXT, \true);
            return;
        }
        if ($expr instanceof Concat) {
            $this->markJoinedStrings($expr->left);
            $this->markJoinedStrings($expr->right);
        }
    }
}
