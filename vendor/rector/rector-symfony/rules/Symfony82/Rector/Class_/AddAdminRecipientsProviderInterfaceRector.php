<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.2/UPGRADE-8.2.md#notifier
 * @see \Rector\Symfony\Tests\Symfony82\Rector\Class_\AddAdminRecipientsProviderInterfaceRector\AddAdminRecipientsProviderInterfaceRectorTest
 */
final class AddAdminRecipientsProviderInterfaceRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const NOTIFIER_INTERFACE = 'Symfony\Component\Notifier\NotifierInterface';
    /**
     * @var string
     */
    private const ADMIN_RECIPIENTS_PROVIDER_INTERFACE = 'Symfony\Component\Notifier\AdminRecipientsProviderInterface';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/notifier', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add AdminRecipientsProviderInterface to a notifier that declares getAdminRecipients()', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Notifier\NotifierInterface;

final class SomeNotifier implements NotifierInterface
{
    public function getAdminRecipients(): array
    {
        return [];
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Notifier\NotifierInterface;

final class SomeNotifier implements NotifierInterface, \Symfony\Component\Notifier\AdminRecipientsProviderInterface
{
    public function getAdminRecipients(): array
    {
        return [];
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
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Class_
    {
        if (!$this->isObjectType($node, new ObjectType(self::NOTIFIER_INTERFACE))) {
            return null;
        }
        if ($this->isObjectType($node, new ObjectType(self::ADMIN_RECIPIENTS_PROVIDER_INTERFACE))) {
            return null;
        }
        $classMethod = $node->getMethod('getAdminRecipients');
        if (!$classMethod instanceof ClassMethod || !$classMethod->isPublic() || $classMethod->isStatic()) {
            return null;
        }
        // the interface declares array return type, an implementation without it would not be compatible
        if (!$classMethod->returnType instanceof Identifier || !$this->isName($classMethod->returnType, 'array')) {
            return null;
        }
        $node->implements[] = new FullyQualified(self::ADMIN_RECIPIENTS_PROVIDER_INTERFACE);
        return $node;
    }
}
