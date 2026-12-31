<?php

declare (strict_types=1);
namespace Rector\DeadCode\PhpDoc;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Property;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use Rector\DeadCode\PhpDoc\Guard\TemplateTypeRemovalGuard;
use Rector\NodeTypeResolver\TypeComparator\TypeComparator;
use Rector\PHPStan\ScopeFetcher;
use Rector\Reflection\ReflectionResolver;
use Rector\StaticTypeMapper\StaticTypeMapper;
final class DeadVarTagValueNodeAnalyzer
{
    /**
     * @readonly
     */
    private TypeComparator $typeComparator;
    /**
     * @readonly
     */
    private StaticTypeMapper $staticTypeMapper;
    /**
     * @readonly
     */
    private TemplateTypeRemovalGuard $templateTypeRemovalGuard;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    public function __construct(TypeComparator $typeComparator, StaticTypeMapper $staticTypeMapper, TemplateTypeRemovalGuard $templateTypeRemovalGuard, ReflectionResolver $reflectionResolver)
    {
        $this->typeComparator = $typeComparator;
        $this->staticTypeMapper = $staticTypeMapper;
        $this->templateTypeRemovalGuard = $templateTypeRemovalGuard;
        $this->reflectionResolver = $reflectionResolver;
    }
    /**
     * @param \PhpParser\Node\Stmt\ClassConst|\PhpParser\Node\Stmt\Expression|\PhpParser\Node\Stmt\Property $node
     */
    public function isDead(VarTagValueNode $varTagValueNode, $node): bool
    {
        if (!$node instanceof Expression && !$node->type instanceof Node) {
            return \false;
        }
        if ($varTagValueNode->description !== '') {
            return \false;
        }
        $targetNode = null;
        if ($node instanceof Expression && $node->expr instanceof Assign) {
            $targetNode = $node->expr->expr;
        } elseif ($node instanceof Property || $node instanceof ClassConst) {
            $targetNode = $node->type;
        }
        // allow Identifier, ComplexType, and Name on Property and ClassConst
        if (!$targetNode instanceof Node) {
            return \false;
        }
        if ($varTagValueNode->type instanceof GenericTypeNode) {
            return \false;
        }
        // is strict type superior to doc type? keep strict type only
        $propertyType = $this->staticTypeMapper->mapPhpParserNodePHPStanType($targetNode);
        $docType = $this->staticTypeMapper->mapPHPStanPhpDocTypeNodeToPHPStanType($varTagValueNode->type, $node);
        if ($node instanceof Expression) {
            $scope = ScopeFetcher::fetch($node);
            // only allow Expr on assign expr
            if (!$targetNode instanceof Expr) {
                return \false;
            }
            $nativeType = $scope->getNativeType($targetNode);
            if (!$docType->equals($nativeType)) {
                return \false;
            }
        }
        if (!$this->templateTypeRemovalGuard->isLegal($docType)) {
            return \false;
        }
        if ($propertyType instanceof UnionType && !$docType instanceof UnionType) {
            if ($this->isDocTypeMoreSpecific($docType, TypeCombinator::removeNull($propertyType))) {
                return \false;
            }
            return !$docType instanceof IntersectionType && !$this->isTypeAlias($varTagValueNode->type, $node);
        }
        if ($propertyType instanceof ObjectType && $docType instanceof ObjectType) {
            if ($docType->equals($propertyType)) {
                return \true;
            }
            // more specific type is already in the property
            return $docType->isSuperTypeOf($propertyType)->yes();
        }
        if ($this->typeComparator->arePhpParserAndPhpStanPhpDocTypesEqual($targetNode, $varTagValueNode->type, $node)) {
            return \true;
        }
        return $docType instanceof UnionType && $this->typeComparator->areTypesEqual(TypeCombinator::removeNull($docType), $propertyType);
    }
    /**
     * Name defined by @phpstan-type or @phpstan-import-type is mapped as unknown class
     */
    private function isTypeAlias(TypeNode $typeNode, Node $node): bool
    {
        if (!$typeNode instanceof IdentifierTypeNode) {
            return \false;
        }
        $classReflection = $this->reflectionResolver->resolveClassReflection($node);
        return $classReflection instanceof ClassReflection && array_key_exists($typeNode->name, $classReflection->getTypeAliases());
    }
    private function isDocTypeMoreSpecific(Type $docType, Type $nativeType): bool
    {
        if ($docType->equals($nativeType)) {
            return \false;
        }
        return $nativeType->isSuperTypeOf($docType)->yes();
    }
}
