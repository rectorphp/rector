<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm214\Rector\StaticCall;

use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/orm/pull/9961
 * @see \Rector\Doctrine\Tests\Orm214\Rector\StaticCall\EntityManagerCreateToConstructorRector\EntityManagerCreateToConstructorRectorTest
 */
final class EntityManagerCreateToConstructorRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const ENTITY_MANAGER = 'Doctrine\ORM\EntityManager';
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change deprecated EntityManager::create() to the constructor, connection params go through DriverManager::getConnection()', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\EntityManager;

$entityManager = EntityManager::create(['driver' => 'pdo_sqlite'], $config);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ORM\EntityManager;

$entityManager = new EntityManager(\Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_sqlite'], $config), $config);
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        // the constructor accepts the event manager since 2.14
        return new ComposerPackageConstraint('doctrine/orm', '>=2.14');
    }
    public function getNodeTypes(): array
    {
        return [StaticCall::class];
    }
    /**
     * @param StaticCall $node
     */
    public function refactor(Node $node): ?New_
    {
        if (!$this->isName($node->name, 'create')) {
            return null;
        }
        if (!$this->isName($node->class, self::ENTITY_MANAGER)) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $args = $node->getArgs();
        if (count($args) < 2) {
            return null;
        }
        if ($this->getType($args[0]->value)->isArray()->yes()) {
            // mirrors EntityManager::createConnection()
            $args[0] = $this->nodeFactory->createArg($this->nodeFactory->createStaticCall('Doctrine\DBAL\DriverManager', 'getConnection', array_slice($args, 0, 3)));
        } elseif (!$this->isObjectType($args[0]->value, new ObjectType('Doctrine\DBAL\Connection'))) {
            return null;
        }
        return new New_(new FullyQualified(self::ENTITY_MANAGER), $args);
    }
}
