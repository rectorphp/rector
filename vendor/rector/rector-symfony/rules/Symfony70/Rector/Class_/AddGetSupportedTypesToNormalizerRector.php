<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony70\Rector\Class_;

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Reflection\ClassReflection;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/symfony/symfony/blob/7.0/UPGRADE-7.0.md#serializer
 *
 * @see \Rector\Symfony\Tests\Symfony70\Rector\Class_\AddGetSupportedTypesToNormalizerRector\AddGetSupportedTypesToNormalizerRectorTest
 */
final class AddGetSupportedTypesToNormalizerRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @var string
     */
    private const GET_SUPPORTED_TYPES_METHOD = 'getSupportedTypes';
    /**
     * @var string[]
     */
    private const NORMALIZER_INTERFACES = ['Symfony\Component\Serializer\Normalizer\NormalizerInterface', 'Symfony\Component\Serializer\Normalizer\DenormalizerInterface'];
    public function __construct(ReflectionResolver $reflectionResolver)
    {
        $this->reflectionResolver = $reflectionResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/serializer', '>=7.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add getSupportedTypes() method to normalizers and denormalizers missing it, as it is required since Symfony 7.0', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class TopicNormalizer implements NormalizerInterface
{
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class TopicNormalizer implements NormalizerInterface
{
    public function getSupportedTypes(?string $format): array
    {
        return ['*' => false];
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
        if ($node->isAbstract()) {
            return null;
        }
        if ($node->getMethod(self::GET_SUPPORTED_TYPES_METHOD) instanceof ClassMethod) {
            return null;
        }
        $classReflection = $this->reflectionResolver->resolveClassReflection($node);
        if (!$classReflection instanceof ClassReflection) {
            return null;
        }
        if (!$this->isNormalizer($classReflection)) {
            return null;
        }
        // handled by CacheableSupportsMethodToGetSupportedTypesRector
        if ($classReflection->implementsInterface('Symfony\Component\Serializer\Normalizer\CacheableSupportsMethodInterface')) {
            return null;
        }
        // already implemented in parent class or trait, e.g. AbstractObjectNormalizer
        $nativeReflection = $classReflection->getNativeReflection();
        if ($nativeReflection->hasMethod(self::GET_SUPPORTED_TYPES_METHOD) && !$nativeReflection->getMethod(self::GET_SUPPORTED_TYPES_METHOD)->isAbstract()) {
            return null;
        }
        $node->stmts[] = $this->createGetSupportedTypesClassMethod();
        return $node;
    }
    private function isNormalizer(ClassReflection $classReflection): bool
    {
        $found = \false;
        foreach (self::NORMALIZER_INTERFACES as $normalizerInterface) {
            if ($classReflection->implementsInterface($normalizerInterface)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function createGetSupportedTypesClassMethod(): ClassMethod
    {
        // keep supports*() result uncached, to preserve behavior
        $supportedTypesArray = new Array_([new ArrayItem($this->nodeFactory->createFalse(), new String_('*'))]);
        return new ClassMethod(self::GET_SUPPORTED_TYPES_METHOD, ['flags' => Modifiers::PUBLIC, 'params' => [new Param(new Variable('format'), null, new NullableType(new Identifier('string')))], 'returnType' => new Identifier('array'), 'stmts' => [new Return_($supportedTypesArray)]]);
    }
}
