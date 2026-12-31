<?php

declare (strict_types=1);
namespace Rector\PHPUnit\NodeAnalyzer;

use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\PhpParser\Comparing\NodeComparator;
/**
 * Leaves out new attributes the node already has with the same arguments, next to the annotation
 */
final class ExistingAttributeFilter
{
    /**
     * @readonly
     */
    private NodeComparator $nodeComparator;
    public function __construct(NodeComparator $nodeComparator)
    {
        $this->nodeComparator = $nodeComparator;
    }
    /**
     * @param AttributeGroup[] $newAttributeGroups
     * @return AttributeGroup[]
     * @param \PhpParser\Node\Stmt\Class_|\PhpParser\Node\Stmt\ClassMethod $node
     */
    public function filter($node, array $newAttributeGroups): array
    {
        return array_values(array_filter($newAttributeGroups, fn(AttributeGroup $attributeGroup): bool => !$this->hasEqualAttribute($node, $attributeGroup->attrs[0])));
    }
    /**
     * @param \PhpParser\Node\Stmt\Class_|\PhpParser\Node\Stmt\ClassMethod $node
     */
    private function hasEqualAttribute($node, Attribute $newAttribute): bool
    {
        foreach ($node->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attribute) {
                if ($this->nodeComparator->areNodesEqual($attribute, $newAttribute)) {
                    return \true;
                }
            }
        }
        return \false;
    }
}
