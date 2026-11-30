<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#httpkernel
 * @see \Rector\Symfony\Tests\Symfony80\Rector\Class_\RemoveAnnotatedClassesToCompileRector\RemoveAnnotatedClassesToCompileRectorTest
 */
final class RemoveAnnotatedClassesToCompileRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/http-kernel', '>=7.1');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated annotated classes to compile from Kernel and Extension classes', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\HttpKernel\DependencyInjection\Extension;

final class SomeExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $this->addAnnotatedClassesToCompile(['App\\Controller\\']);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\HttpKernel\DependencyInjection\Extension;

final class SomeExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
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
        $isExtension = $this->isObjectType($node, new ObjectType('Symfony\Component\HttpKernel\DependencyInjection\Extension'));
        if (!$isExtension && !$this->isObjectType($node, new ObjectType('Symfony\Component\HttpKernel\Kernel'))) {
            return null;
        }
        $hasChanged = \false;
        foreach ($node->stmts as $key => $classStmt) {
            if (!$classStmt instanceof ClassMethod) {
                continue;
            }
            if ($this->isName($classStmt, 'getAnnotatedClassesToCompile') || !$isExtension && $this->isName($classStmt, 'setAnnotatedClassCache')) {
                unset($node->stmts[$key]);
                $hasChanged = \true;
                continue;
            }
            if ($isExtension && $this->removeAddAnnotatedClassesToCompileCalls($classStmt)) {
                $hasChanged = \true;
            }
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
    private function removeAddAnnotatedClassesToCompileCalls(ClassMethod $classMethod): bool
    {
        $hasChanged = \false;
        foreach ((array) $classMethod->stmts as $key => $stmt) {
            if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
                continue;
            }
            $methodCall = $stmt->expr;
            if (!$methodCall->var instanceof Variable || !$this->isName($methodCall->var, 'this')) {
                continue;
            }
            if (!$this->isName($methodCall->name, 'addAnnotatedClassesToCompile')) {
                continue;
            }
            unset($classMethod->stmts[$key]);
            $hasChanged = \true;
        }
        return $hasChanged;
    }
}
