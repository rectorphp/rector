<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony73\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/7.4/UPGRADE-7.3.md#optionsresolver
 * @see \Rector\Symfony\Tests\Symfony73\Rector\MethodCall\NestedOptionsSetDefaultToSetOptionsRector\NestedOptionsSetDefaultToSetOptionsRectorTest
 */
final class NestedOptionsSetDefaultToSetOptionsRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const OPTIONS_RESOLVER_CLASS = 'Symfony\Component\OptionsResolver\OptionsResolver';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/options-resolver', '>=7.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace nested options defined via setDefault() with setOptions(), as Symfony 8.0 treats the closure as a plain default value', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\OptionsResolver\OptionsResolver;

$resolver->setDefault('encryption', function (OptionsResolver $resolver) {
    $resolver->setDefined(['type', 'key']);
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\OptionsResolver\OptionsResolver;

$resolver->setOptions('encryption', function (OptionsResolver $resolver) {
    $resolver->setDefined(['type', 'key']);
});
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if (!$this->isName($node->name, 'setDefault')) {
            return null;
        }
        if ($node->isPartialFunctionApplication() || count($node->getRawArgs()) !== 2) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType(self::OPTIONS_RESOLVER_CLASS))) {
            return null;
        }
        $value = $node->getArgs()[1]->value;
        if (!$value instanceof Closure && !$value instanceof ArrowFunction) {
            return null;
        }
        $firstParam = $value->params[0] ?? null;
        if ($firstParam === null || $firstParam->type === null) {
            return null;
        }
        if (!$this->isName($firstParam->type, self::OPTIONS_RESOLVER_CLASS)) {
            return null;
        }
        $node->name = new Identifier('setOptions');
        return $node;
    }
}
