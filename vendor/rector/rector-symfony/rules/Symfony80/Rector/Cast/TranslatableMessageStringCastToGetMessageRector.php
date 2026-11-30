<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\Cast;

use PhpParser\Node;
use PhpParser\Node\Expr\Cast\String_;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#translation
 * @see \Rector\Symfony\Tests\Symfony80\Rector\Cast\TranslatableMessageStringCastToGetMessageRector\TranslatableMessageStringCastToGetMessageRectorTest
 */
final class TranslatableMessageStringCastToGetMessageRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/translation', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated string cast of TranslatableMessage with getMessage() call', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Translation\TranslatableMessage;

function run(TranslatableMessage $translatableMessage): string
{
    return (string) $translatableMessage;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Translation\TranslatableMessage;

function run(TranslatableMessage $translatableMessage): string
{
    return $translatableMessage->getMessage();
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [String_::class];
    }
    /**
     * @param String_ $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if (!$this->isObjectType($node->expr, new ObjectType('Symfony\Component\Translation\TranslatableMessage'))) {
            return null;
        }
        return new MethodCall($node->expr, 'getMessage');
    }
}
