<?php

declare (strict_types=1);
namespace Rector\Doctrine\Odm21\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/mongodb-odm/blob/2.1.x/UPGRADE-2.1.md
 *
 * @see \Rector\Doctrine\Tests\Odm21\Rector\Class_\IdGeneratorParentToInterfaceRector\IdGeneratorParentToInterfaceRectorTest
 */
final class IdGeneratorParentToInterfaceRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const ID_GENERATOR = 'Doctrine\ODM\MongoDB\Id\IdGenerator';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/mongodb-odm', '>=2.1 <5.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated empty AbstractIdGenerator parent with IdGenerator interface', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ODM\MongoDB\Id\AbstractIdGenerator;

final class CustomIdGenerator extends AbstractIdGenerator
{
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ODM\MongoDB\Id\AbstractIdGenerator;

final class CustomIdGenerator implements \Doctrine\ODM\MongoDB\Id\IdGenerator
{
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
        if (!$node->extends instanceof Name) {
            return null;
        }
        if (!$this->isName($node->extends, 'Doctrine\ODM\MongoDB\Id\AbstractIdGenerator')) {
            return null;
        }
        $node->extends = null;
        foreach ($node->implements as $implement) {
            if ($this->isName($implement, self::ID_GENERATOR)) {
                return $node;
            }
        }
        $node->implements[] = new FullyQualified(self::ID_GENERATOR);
        return $node;
    }
}
