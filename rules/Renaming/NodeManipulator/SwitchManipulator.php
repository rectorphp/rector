<?php

declare (strict_types=1);
namespace Rector\Renaming\NodeManipulator;

use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Nop;
use Rector\NodeTypeResolver\Node\AttributeKey;
final class SwitchManipulator
{
    /**
     * @param Stmt[] $stmts
     * @return Stmt[]
     */
    public function removeBreakNodes(array $stmts): array
    {
        foreach ($stmts as $key => $node) {
            if (!$node instanceof Break_) {
                continue;
            }
            if (!$node->num instanceof Int_ || $node->num->value === 1) {
                // the stmts after break are never reached
                $stmts = array_slice($stmts, 0, $key);
                // keep the comments of the break
                if ($node->getComments() !== []) {
                    $stmts[] = new Nop([AttributeKey::COMMENTS => $node->getComments()]);
                }
                return $stmts;
            }
            $node->num = $node->num->value === 2 ? null : new Int_($node->num->value - 1);
        }
        return $stmts;
    }
}
