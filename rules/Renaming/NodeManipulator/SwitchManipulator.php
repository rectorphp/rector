<?php

declare (strict_types=1);
namespace Rector\Renaming\NodeManipulator;

use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Break_;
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
                return array_slice($stmts, 0, $key);
            }
            $node->num = $node->num->value === 2 ? null : new Int_($node->num->value - 1);
        }
        return $stmts;
    }
}
