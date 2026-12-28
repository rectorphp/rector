<?php

declare (strict_types=1);
namespace Rector\Php84\NodeManipulator;

use PhpParser\Comment;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use Rector\BetterPhpDocParser\Comment\CommentsMerger;
use Rector\NodeTypeResolver\Node\AttributeKey;
/**
 * Moves comments of a replaced foreach with a single if to the new stmt
 * @see \Rector\Tests\Php84\NodeManipulator\ForeachCommentsKeeperTest
 */
final class ForeachCommentsKeeper
{
    /**
     * @readonly
     */
    private CommentsMerger $commentsMerger;
    public function __construct(CommentsMerger $commentsMerger)
    {
        $this->commentsMerger = $commentsMerger;
    }
    public function keep(Stmt $newStmt, Foreach_ $foreach, If_ $if, ?Stmt $prevStmt, ?Stmt $nextStmt): void
    {
        /** @var Node[] $mergedNodes */
        $mergedNodes = array_filter(array_merge([$prevStmt, $foreach, $if, $if->cond], $if->stmts, [$nextStmt]));
        $this->commentsMerger->keepComments($newStmt, $mergedNodes);
        // foreach variables do not exist outside the arrow function, so their @var would be invalid
        $comments = array_filter($newStmt->getComments(), fn(Comment $comment): bool => !$this->isForeachVariableVarDoc($comment, $foreach));
        $newStmt->setAttribute(AttributeKey::COMMENTS, array_values($comments));
    }
    private function isForeachVariableVarDoc(Comment $comment, Foreach_ $foreach): bool
    {
        if (!$comment instanceof Doc) {
            return \false;
        }
        // only a lone @var without description, to avoid losing any text
        if (preg_match('#^/\*\*[\s*]*@var\s[^@\n]+\s\$(?<name>\w+)[\s*]*\*/$#', $comment->getText(), $match) !== 1) {
            return \false;
        }
        $found = \false;
        foreach ([$foreach->keyVar, $foreach->valueVar] as $foreachVar) {
            if ($foreachVar instanceof Variable && $foreachVar->name === $match['name']) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
