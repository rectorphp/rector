<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\Attribute;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * AutowireLocator names its first parameter $services, not $tag
 *
 * @changelog https://github.com/symfony/symfony/blob/7.4/UPGRADE-7.1.md#dependencyinjection
 * @see \Rector\Symfony\Tests\Symfony80\Rector\Attribute\TaggedLocatorToAutowireLocatorRector\TaggedLocatorToAutowireLocatorRectorTest
 */
final class TaggedLocatorToAutowireLocatorRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/dependency-injection', '>=7.1');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace #[TaggedLocator] with #[AutowireLocator], renaming the "tag" named argument to "services"', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\DependencyInjection\Attribute\TaggedLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class SomeService
{
    public function __construct(
        #[TaggedLocator(tag: 'app.handler')]
        private ServiceLocator $handlers
    ) {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\DependencyInjection\ServiceLocator;

final class SomeService
{
    public function __construct(
        #[\Symfony\Component\DependencyInjection\Attribute\AutowireLocator(services: 'app.handler')]
        private ServiceLocator $handlers
    ) {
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
        return [Attribute::class];
    }
    /**
     * @param Attribute $node
     */
    public function refactor(Node $node): ?Attribute
    {
        if (!$this->isName($node->name, 'Symfony\Component\DependencyInjection\Attribute\TaggedLocator')) {
            return null;
        }
        $node->name = new FullyQualified('Symfony\Component\DependencyInjection\Attribute\AutowireLocator');
        foreach ($node->args as $arg) {
            if ($arg->name instanceof Identifier && $this->isName($arg->name, 'tag')) {
                $arg->name = new Identifier('services');
            }
        }
        return $node;
    }
}
