<?php

declare (strict_types=1);
namespace Rector\Contract\PhpParser;

use PhpParser\Node;
/**
 * Decorating node visitor, that is called only on nodes of the given types, instead of every node in the file.
 * It can only set attributes, what enterNode() and leaveNode() return is not used.
 */
interface NodeTypeDecoratingNodeVisitorInterface extends \Rector\Contract\PhpParser\DecoratingNodeVisitorInterface
{
    /**
     * Types of all nodes that enterNode() and leaveNode() work with
     *
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array;
}
