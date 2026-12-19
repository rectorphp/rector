<?php

declare (strict_types=1);
namespace Rector\Php71\Rector\List_;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Stmt\Foreach_;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php71\Rector\List_\ListToArrayDestructRector\ListToArrayDestructRectorTest
 */
final class ListToArrayDestructRector extends AbstractRector implements MinPhpVersionInterface
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change `list()` to array destruct', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        list($id1, $name1) = $data;

        foreach ($data as list($id, $name)) {
        }
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        [$id1, $name1] = $data;

        foreach ($data as [$id, $name]) {
        }
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Assign::class, Foreach_::class];
    }
    /**
     * @param Assign|Foreach_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof Assign) {
            if (!$node->var instanceof List_) {
                return null;
            }
            if ($node->var->getAttribute(AttributeKey::KIND) === List_::KIND_ARRAY) {
                return null;
            }
            $node->var = $this->createShortList($node->var);
            return $node;
        }
        if (!$node->valueVar instanceof List_) {
            return null;
        }
        if ($node->valueVar->getAttribute(AttributeKey::KIND) === List_::KIND_ARRAY) {
            return null;
        }
        $node->valueVar = $this->createShortList($node->valueVar);
        return $node;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_71;
    }
    private function createShortList(List_ $list): List_
    {
        // nested list() must be changed as well, as PHP does not allow to mix it with []
        foreach ($list->items as $arrayItem) {
            if ($arrayItem instanceof ArrayItem && $arrayItem->value instanceof List_) {
                $arrayItem->value = $this->createShortList($arrayItem->value);
            }
        }
        // list() keeps a trailing comma as a null item, [] does not: printed multiline, it becomes an empty entry
        $items = $list->items;
        if (end($items) === null) {
            array_pop($items);
        }
        return new List_($items, [AttributeKey::KIND => List_::KIND_ARRAY]);
    }
}
