<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
/**
 * Checks a constructor param, or its promoted property, is only used to call the given methods
 *
 * @see \Rector\Symfony\Tests\Symfony82\NodeAnalyzer\AutowiredParamUsageAnalyzerTest
 */
final class AutowiredParamUsageAnalyzer
{
    /**
     * @param string[] $allowedMethodNames
     */
    public function isOnlyCalledWith(Class_ $class, ClassMethod $constructClassMethod, Param $param, array $allowedMethodNames): bool
    {
        // explicit wiring, e.g. #[Autowire] or #[Target]
        if ($param->attrGroups !== []) {
            return \false;
        }
        if (!$param->var instanceof Variable || !is_string($param->var->name)) {
            return \false;
        }
        $paramName = $param->var->name;
        $nodeFinder = new NodeFinder();
        $usages = $nodeFinder->find((array) $constructClassMethod->stmts, static fn(Node $node): bool => $node instanceof Variable && $node->name === $paramName);
        if ($param->isPromoted()) {
            // child classes or traits could use the property in other ways
            if (!$param->isPrivate() || $class->getTraitUses() !== []) {
                return \false;
            }
            $propertyFetches = $nodeFinder->find($class->stmts, static fn(Node $node): bool => $node instanceof PropertyFetch && $node->var instanceof Variable && $node->var->name === 'this' && $node->name instanceof Identifier && $node->name->toString() === $paramName);
            $usages = array_merge($usages, $propertyFetches);
        }
        $allowedCallers = [];
        foreach ($nodeFinder->findInstanceOf($class->stmts, MethodCall::class) as $methodCall) {
            if ($methodCall->name instanceof Identifier && in_array($methodCall->name->toString(), $allowedMethodNames, \true)) {
                $allowedCallers[spl_object_id($methodCall->var)] = \true;
            }
        }
        $found = \true;
        foreach ($usages as $usage) {
            if (!isset($allowedCallers[spl_object_id($usage)])) {
                $found = \false;
                break;
            }
        }
        return $found;
    }
}
