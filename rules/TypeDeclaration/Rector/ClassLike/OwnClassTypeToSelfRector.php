<?php

declare (strict_types=1);
namespace Rector\TypeDeclaration\Rector\ClassLike;

use PhpParser\Node;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\UnionType;
use Rector\Enum\ObjectReference;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\TypeDeclaration\Rector\ClassLike\OwnClassTypeToSelfRector\OwnClassTypeToSelfRectorTest
 */
final class OwnClassTypeToSelfRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change current class name in property, param and return types to `self`', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    private ?SomeClass $parent = null;

    public function merge(SomeClass $someClass): SomeClass
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    private ?self $parent = null;

    public function merge(self $someClass): self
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
        // traits are left out, as self there refers to the class using the trait
        return [Class_::class, Interface_::class, Enum_::class];
    }
    /**
     * @param Class_|Interface_|Enum_ $node
     */
    public function refactor(Node $node): ?Node
    {
        // anonymous class
        if (!$node->name instanceof Identifier) {
            return null;
        }
        $className = $this->getName($node);
        if ($className === null) {
            return null;
        }
        $hasChanged = \false;
        foreach ($node->getProperties() as $property) {
            if ($this->isOwnClassName($property->type, $className)) {
                $property->type = new Name(ObjectReference::SELF);
                $hasChanged = \true;
            } elseif ($this->refactorInnerTypes($property->type, $className)) {
                $hasChanged = \true;
            }
        }
        foreach ($node->getMethods() as $classMethod) {
            if ($this->isOwnClassName($classMethod->returnType, $className)) {
                $classMethod->returnType = new Name(ObjectReference::SELF);
                $hasChanged = \true;
            } elseif ($this->refactorInnerTypes($classMethod->returnType, $className)) {
                $hasChanged = \true;
            }
            foreach ($classMethod->params as $param) {
                if ($this->isOwnClassName($param->type, $className)) {
                    $param->type = new Name(ObjectReference::SELF);
                    $hasChanged = \true;
                } elseif ($this->refactorInnerTypes($param->type, $className)) {
                    $hasChanged = \true;
                }
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorInnerTypes(?Node $type, string $className): bool
    {
        if ($type instanceof NullableType) {
            if (!$this->isOwnClassName($type->type, $className)) {
                return \false;
            }
            $type->type = new Name(ObjectReference::SELF);
            return \true;
        }
        if (!$type instanceof UnionType && !$type instanceof IntersectionType) {
            return \false;
        }
        // avoid duplicated "self|self", that is a fatal error
        foreach ($type->types as $innerType) {
            if ($this->isName($innerType, ObjectReference::SELF)) {
                return \false;
            }
        }
        $hasChanged = \false;
        foreach ($type->types as $key => $innerType) {
            if ($this->isOwnClassName($innerType, $className)) {
                $type->types[$key] = new Name(ObjectReference::SELF);
                $hasChanged = \true;
            } elseif ($this->refactorInnerTypes($innerType, $className)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged;
    }
    private function isOwnClassName(?Node $type, string $className): bool
    {
        return $type instanceof Name && $this->isName($type, $className);
    }
}
