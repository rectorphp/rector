<?php

declare (strict_types=1);
namespace Rector\Symfony\Configs\Rector\Closure;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Configs\NodeDecorator\ServiceDefaultsCallClosureDecorator;
use Rector\Symfony\NodeAnalyzer\SymfonyPhpClosureDetector;
/**
 * @see \Rector\Symfony\Tests\Configs\Rector\Closure\FromServicePublicToDefaultsPublicRector\FromServicePublicToDefaultsPublicRectorTest
 */
final class FromServicePublicToDefaultsPublicRector extends AbstractRector
{
    /**
     * @readonly
     */
    private SymfonyPhpClosureDetector $symfonyPhpClosureDetector;
    /**
     * @readonly
     */
    private ServiceDefaultsCallClosureDecorator $serviceDefaultsCallClosureDecorator;
    public function __construct(SymfonyPhpClosureDetector $symfonyPhpClosureDetector, ServiceDefaultsCallClosureDecorator $serviceDefaultsCallClosureDecorator)
    {
        $this->symfonyPhpClosureDetector = $symfonyPhpClosureDetector;
        $this->serviceDefaultsCallClosureDecorator = $serviceDefaultsCallClosureDecorator;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Instead of per service public() call, use it once in $services->defaults()->public()', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();

    $services->set(SomeCommand::class)
        ->public();

    $services->set(AnotherCommand::class)
        ->public();

    $services->set(NextCommand::class)
        ->public();
};
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();

    $services->defaults()->public();

    $services->set(SomeCommand::class);
    $services->set(AnotherCommand::class);
    $services->set(NextCommand::class);
};
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Closure::class];
    }
    /**
     * @param Closure $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->symfonyPhpClosureDetector->detect($node)) {
            return null;
        }
        $hasDefaultsPublic = $this->symfonyPhpClosureDetector->hasDefaultsConfigured($node, 'public');
        // defaults()->public() is added only after $services assign
        if (!$hasDefaultsPublic && !$this->hasServicesAssign($node)) {
            return null;
        }
        $hasChanged = \false;
        $this->traverseNodesWithCallable($node->stmts, function (Node $node) use (&$hasChanged): ?Expr {
            if (!$node instanceof MethodCall) {
                return null;
            }
            if (!$this->isName($node->name, 'public')) {
                return null;
            }
            // skip ->public(false)
            if ($node->args !== []) {
                return null;
            }
            // skip ->defaults()->public(), aliases do not use defaults
            if ($this->isChainedOn($node, 'defaults') || $this->isChainedOn($node, 'alias')) {
                return null;
            }
            $hasChanged = \true;
            return $node->var;
        });
        if ($hasChanged === \false) {
            return null;
        }
        if ($hasDefaultsPublic === \false) {
            $this->serviceDefaultsCallClosureDecorator->decorate($node, 'public');
        }
        return $node;
    }
    private function isChainedOn(MethodCall $methodCall, string $methodName): bool
    {
        $currentMethodCall = $methodCall;
        while ($currentMethodCall instanceof MethodCall) {
            if ($this->isName($currentMethodCall->name, $methodName)) {
                return \true;
            }
            $currentMethodCall = $currentMethodCall->var;
        }
        return \false;
    }
    private function hasServicesAssign(Closure $closure): bool
    {
        $found = \false;
        foreach ($closure->stmts as $stmt) {
            if ($stmt instanceof Expression && $stmt->expr instanceof Assign && $this->isName($stmt->expr->var, 'services')) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
