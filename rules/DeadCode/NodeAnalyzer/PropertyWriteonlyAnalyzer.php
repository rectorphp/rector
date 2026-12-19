<?php

declare (strict_types=1);
namespace Rector\DeadCode\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Cast\Array_;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Foreach_;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
final class PropertyWriteonlyAnalyzer
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * Functions that read all object properties, including private ones
     *
     * @var string[]
     */
    private const OBJECT_READING_FUNCTIONS = ['get_object_vars', 'get_mangled_object_vars', 'array_walk', 'serialize', 'var_export'];
    public function __construct(BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    public function hasClassDynamicPropertyNames(Class_ $class): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($class, function (Node $node): bool {
            if ($node instanceof FuncCall && $this->isObjectReadingFuncCallOnThis($node)) {
                return \true;
            }
            // all properties are read by iterating or casting $this
            if (($node instanceof Foreach_ || $node instanceof Array_) && $this->isThisOrItsClone($node->expr)) {
                return \true;
            }
            // $this is aliased, its properties can be read via the alias
            if ($node instanceof Assign && $node->var instanceof Variable && $this->isThisVariable($node->expr)) {
                return \true;
            }
            if (!$node instanceof PropertyFetch && !$node instanceof NullsafePropertyFetch) {
                return \false;
            }
            // has dynamic name - could be anything
            return $node->name instanceof Expr;
        });
    }
    /**
     * The property fetches are always only assigned to, nothing else
     *
     * @param array<PropertyFetch|StaticPropertyFetch|NullsafePropertyFetch> $propertyFetches
     */
    public function arePropertyFetchesExclusivelyBeingAssignedTo(array $propertyFetches): bool
    {
        foreach ($propertyFetches as $propertyFetch) {
            if ((bool) $propertyFetch->getAttribute(AttributeKey::IS_MULTI_ASSIGN, \false)) {
                return \false;
            }
            if ((bool) $propertyFetch->getAttribute(AttributeKey::IS_ASSIGNED_TO, \false)) {
                return \false;
            }
            if ((bool) $propertyFetch->getAttribute(AttributeKey::IS_BEING_ASSIGNED, \false)) {
                continue;
            }
            return \false;
        }
        return \true;
    }
    private function isObjectReadingFuncCallOnThis(FuncCall $funcCall): bool
    {
        if ($funcCall->isFirstClassCallable()) {
            return \false;
        }
        if (!$this->nodeNameResolver->isNames($funcCall, self::OBJECT_READING_FUNCTIONS)) {
            return \false;
        }
        $found = \false;
        foreach ($funcCall->getArgs() as $arg) {
            if ($this->isThisOrItsClone($arg->value)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function isThisOrItsClone(Expr $expr): bool
    {
        if ($expr instanceof Clone_) {
            return $this->isThisVariable($expr->expr);
        }
        return $this->isThisVariable($expr);
    }
    private function isThisVariable(Expr $expr): bool
    {
        return $expr instanceof Variable && $expr->name === 'this';
    }
}
