<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.2/UPGRADE-8.2.md#messenger
 * @see \Rector\Symfony\Tests\Symfony82\Rector\New_\RemoveSigningSerializerMessageTypesArgumentRector\RemoveSigningSerializerMessageTypesArgumentRectorTest
 */
final class RemoveSigningSerializerMessageTypesArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/messenger', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated list of message types passed to SigningSerializer, so it signs every message', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Messenger\Transport\Serialization\SigningSerializer;

$serializer = new SigningSerializer($serializer, $signingKey, [RunCommandMessage::class], 'sha512');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Messenger\Transport\Serialization\SigningSerializer;

$serializer = new SigningSerializer($serializer, $signingKey, 'sha512');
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
        if (!$this->isName($node->class, 'Symfony\Component\Messenger\Transport\Serialization\SigningSerializer')) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $args = $node->getArgs();
        foreach ($args as $arg) {
            if ($arg->name instanceof Identifier || $arg->unpack) {
                return null;
            }
        }
        $messageTypesArg = $args[2] ?? null;
        if (!$messageTypesArg instanceof Arg) {
            return null;
        }
        if (!$this->getType($messageTypesArg->value)->isArray()->yes()) {
            return null;
        }
        unset($node->args[2]);
        $node->args = array_values($node->args);
        return $node;
    }
}
