<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * Renames calls only - an add() override keeps its name, as addCommand() has a wider signature
 *
 * @changelog https://github.com/symfony/symfony/blob/7.4/UPGRADE-7.4.md#console
 * @see \Rector\Symfony\Tests\Symfony80\Rector\MethodCall\ApplicationAddToAddCommandRector\ApplicationAddToAddCommandRectorTest
 */
final class ApplicationAddToAddCommandRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/console', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename Application::add() calls to Application::addCommand()', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Console\Application;

$application = new Application();
$application->add(new SomeCommand());
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Console\Application;

$application = new Application();
$application->addCommand(new SomeCommand());
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, StaticCall::class];
    }
    /**
     * @param MethodCall|StaticCall $node
     * @return \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall|null
     */
    public function refactor(Node $node)
    {
        if (!$this->isName($node->name, 'add')) {
            return null;
        }
        $caller = $node instanceof MethodCall ? $node->var : $node->class;
        if (!$this->isObjectType($caller, new ObjectType('Symfony\Component\Console\Application'))) {
            return null;
        }
        $node->name = new Identifier('addCommand');
        return $node;
    }
}
