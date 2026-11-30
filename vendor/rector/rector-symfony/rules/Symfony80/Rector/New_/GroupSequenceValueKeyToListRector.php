<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#validator
 * @see \Rector\Symfony\Tests\Symfony80\Rector\New_\GroupSequenceValueKeyToListRector\GroupSequenceValueKeyToListRectorTest
 */
final class GroupSequenceValueKeyToListRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ValueResolver $valueResolver)
    {
        $this->valueResolver = $valueResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/validator', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Pass groups directly to GroupSequence instead of an associative array with "value" key', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints\GroupSequence;

$groupSequence = new GroupSequence(['value' => ['group 1', 'group 2']]);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints\GroupSequence;

$groupSequence = new GroupSequence(['group 1', 'group 2']);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [New_::class];
    }
    /**
     * @param New_ $node
     */
    public function refactor(Node $node): ?New_
    {
        if (!$this->isName($node->class, 'Symfony\Component\Validator\Constraints\GroupSequence')) {
            return null;
        }
        if (count($node->args) !== 1 || !$node->args[0] instanceof Arg) {
            return null;
        }
        $array = $node->args[0]->value;
        if (!$array instanceof Array_ || count($array->items) !== 1) {
            return null;
        }
        $onlyItem = $array->items[0];
        if ($onlyItem->key === null || $this->valueResolver->getValue($onlyItem->key) !== 'value') {
            return null;
        }
        if (!$onlyItem->value instanceof Array_) {
            return null;
        }
        $node->args[0]->value = $onlyItem->value;
        return $node;
    }
}
