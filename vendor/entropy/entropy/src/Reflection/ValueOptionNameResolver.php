<?php

declare (strict_types=1);
namespace RectorPrefix202612\Entropy\Reflection;

use RectorPrefix202612\Entropy\Attribute\RelatedTest;
use RectorPrefix202612\Entropy\Tests\Reflection\ValueOptionNameResolver\ValueOptionNameResolverTest;
use ReflectionMethod;
use ReflectionNamedType;
final class ValueOptionNameResolver
{
    /**
     * Option names that carry a value, so the parser knows which "--name"
     * consumes the next token. Every non-bool run() parameter takes a value;
     * a bool parameter is a flag and never does.
     *
     * @return array<string, bool> map: optionName => whether it collects many values
     */
    public static function resolve(ReflectionMethod $reflectionMethod): array
    {
        $valueOptionNames = [];
        foreach ($reflectionMethod->getParameters() as $reflectionParameter) {
            $type = $reflectionParameter->getType();
            // flags take no value
            if ($type instanceof ReflectionNamedType && $type->getName() === 'bool') {
                continue;
            }
            $optionName = OptionNameResolver::resolve($reflectionParameter);
            $valueOptionNames[$optionName] = OptionNameResolver::isArray($reflectionParameter);
        }
        return $valueOptionNames;
    }
}
