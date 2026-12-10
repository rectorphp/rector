<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/7.4/UPGRADE-7.4.md#validator
 * @see \Rector\Symfony\Tests\Symfony80\Rector\New_\ChoiceListToChoicesNamedArgumentRector\ChoiceListToChoicesNamedArgumentRectorTest
 */
final class ChoiceListToChoicesNamedArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const CHOICE_CLASS = 'Symfony\Component\Validator\Constraints\Choice';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/validator', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Pass list of choices to the Choice constraint via "choices" named argument instead of the first argument', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints\Choice;

$constraint = new Choice(['draft', 'published']);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints\Choice;

$constraint = new Choice(choices: ['draft', 'published']);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [New_::class, Attribute::class];
    }
    /**
     * @param New_|Attribute $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof New_) {
            if ($node->isPartialFunctionApplication() || !$this->isName($node->class, self::CHOICE_CLASS)) {
                return null;
            }
        } elseif (!$this->isName($node->name, self::CHOICE_CLASS)) {
            return null;
        }
        // other positional arguments would follow the named one, which is not allowed
        if (count($node->args) !== 1) {
            return null;
        }
        $firstArg = $node->args[0];
        if (!$firstArg instanceof Arg || $firstArg->unpack) {
            return null;
        }
        if ($firstArg->name instanceof Identifier && $firstArg->name->toString() !== 'options') {
            return null;
        }
        if (!$this->isNonEmptyList($firstArg->value)) {
            return null;
        }
        $firstArg->name = new Identifier('choices');
        return $node;
    }
    private function isNonEmptyList(Expr $expr): bool
    {
        if ($expr instanceof Array_) {
            if ($expr->items === []) {
                return \false;
            }
            $found = \true;
            foreach ($expr->items as $item) {
                if (!(!$item->key instanceof Expr && !$item->unpack)) {
                    $found = \false;
                    break;
                }
            }
            return $found;
        }
        $type = $this->getType($expr);
        if (!$type->isConstantArray()->yes()) {
            return \false;
        }
        return $type->isList()->yes() && $type->isIterableAtLeastOnce()->yes();
    }
}
