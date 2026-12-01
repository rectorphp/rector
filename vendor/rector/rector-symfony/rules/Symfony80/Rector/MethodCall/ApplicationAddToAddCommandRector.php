<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * Renames calls only - an add() override keeps its name, as addCommand() has a wider signature.
 * Calls resolving to a custom add() override are skipped, as addCommand() would bypass it.
 *
 * @changelog https://github.com/symfony/symfony/blob/7.4/UPGRADE-7.4.md#console
 * @see \Rector\Symfony\Tests\Symfony80\Rector\MethodCall\ApplicationAddToAddCommandRector\ApplicationAddToAddCommandRectorTest
 */
final class ApplicationAddToAddCommandRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const CONSOLE_APPLICATION_CLASS = 'Symfony\Component\Console\Application';
    /**
     * @var string
     */
    private const FRAMEWORK_BUNDLE_APPLICATION_CLASS = 'Symfony\Bundle\FrameworkBundle\Console\Application';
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
        if (!$this->isObjectType($caller, new ObjectType(self::CONSOLE_APPLICATION_CLASS))) {
            return null;
        }
        if (!$this->isAddDeclaredBySymfony($caller)) {
            return null;
        }
        $node->name = new Identifier('addCommand');
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr|\PhpParser\Node\Name $caller
     */
    private function isAddDeclaredBySymfony($caller): bool
    {
        foreach ($this->getType($caller)->getObjectClassReflections() as $classReflection) {
            if (!$classReflection->hasNativeMethod('add')) {
                return \false;
            }
            $addDeclaringClass = $classReflection->getNativeMethod('add')->getDeclaringClass();
            if ($addDeclaringClass->getName() === self::CONSOLE_APPLICATION_CLASS) {
                continue;
            }
            if ($addDeclaringClass->getName() !== self::FRAMEWORK_BUNDLE_APPLICATION_CLASS) {
                return \false;
            }
            // framework-bundle < 7.4 has no addCommand() override, the console one would skip registerCommands()
            if (!$this->declaresOwnAddCommand($addDeclaringClass)) {
                return \false;
            }
        }
        return \true;
    }
    private function declaresOwnAddCommand(ClassReflection $classReflection): bool
    {
        if (!$classReflection->hasNativeMethod('addCommand')) {
            return \false;
        }
        $addCommandDeclaringClass = $classReflection->getNativeMethod('addCommand')->getDeclaringClass();
        return $addCommandDeclaringClass->getName() === $classReflection->getName();
    }
}
