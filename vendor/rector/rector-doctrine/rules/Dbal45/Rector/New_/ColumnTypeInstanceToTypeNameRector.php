<?php

declare (strict_types=1);
namespace Rector\Doctrine\Dbal45\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/dbal/pull/7490
 *
 * @see \Rector\Doctrine\Tests\Dbal45\Rector\New_\ColumnTypeInstanceToTypeNameRector\ColumnTypeInstanceToTypeNameRectorTest
 */
final class ColumnTypeInstanceToTypeNameRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/dbal', '>=4.5');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Pass type name instead of Type instance to Column constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;

$column = new Column('id', Type::getType(Types::INTEGER));
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;

$column = new Column('id', Types::INTEGER);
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
        if (!$this->isName($node->class, 'Doctrine\DBAL\Schema\Column')) {
            return null;
        }
        $typeArg = $node->args[1] ?? null;
        if (!$typeArg instanceof Arg || !$typeArg->value instanceof StaticCall) {
            return null;
        }
        $staticCall = $typeArg->value;
        if (!$this->isName($staticCall->class, 'Doctrine\DBAL\Types\Type')) {
            return null;
        }
        if (!$this->isName($staticCall->name, 'getType') || $staticCall->isPartialFunctionApplication()) {
            return null;
        }
        $typeNameArg = $staticCall->getArgs()[0] ?? null;
        if (!$typeNameArg instanceof Arg || $typeNameArg->unpack || $typeNameArg->name instanceof Identifier) {
            return null;
        }
        $typeArg->value = $typeNameArg->value;
        return $node;
    }
}
