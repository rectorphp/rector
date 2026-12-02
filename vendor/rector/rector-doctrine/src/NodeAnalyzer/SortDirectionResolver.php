<?php

declare (strict_types=1);
namespace Rector\Doctrine\NodeAnalyzer;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use Rector\Doctrine\Enum\DoctrineClass;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Node\Value\ValueResolver;
final class SortDirectionResolver
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    public function __construct(ValueResolver $valueResolver, NodeNameResolver $nodeNameResolver)
    {
        $this->valueResolver = $valueResolver;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    /**
     * Extracts a normalized 'asc' or 'desc' string from strings and constants.
     */
    public function resolve(Expr $expr): ?string
    {
        // Order::Ascending->value
        if ($expr instanceof PropertyFetch && $this->nodeNameResolver->isName($expr->name, 'value') && $expr->var instanceof ClassConstFetch && $this->nodeNameResolver->isName($expr->var->class, DoctrineClass::ORDER)) {
            return $this->resolve($expr->var);
        }
        if ($expr instanceof ClassConstFetch && $expr->name instanceof Identifier) {
            if ($this->nodeNameResolver->isName($expr->class, 'SortDirection')) {
                return null;
            }
            $normalized = strtolower($expr->name->toString());
            if (in_array($normalized, ['asc', 'ascending'], \true)) {
                return 'asc';
            }
            if (in_array($normalized, ['desc', 'descending'], \true)) {
                return 'desc';
            }
        }
        $value = $this->valueResolver->getValue($expr);
        if (is_string($value)) {
            $normalized = strtolower($value);
            if ($normalized === 'asc' || $normalized === 'desc') {
                return $normalized;
            }
        }
        return null;
    }
}
