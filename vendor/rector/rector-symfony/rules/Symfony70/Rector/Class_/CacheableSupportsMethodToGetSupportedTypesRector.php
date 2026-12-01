<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony70\Rector\Class_;

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/symfony/symfony/blob/7.0/UPGRADE-7.0.md#serializer
 *
 * @see \Rector\Symfony\Tests\Symfony70\Rector\Class_\CacheableSupportsMethodToGetSupportedTypesRector\CacheableSupportsMethodToGetSupportedTypesRectorTest
 */
final class CacheableSupportsMethodToGetSupportedTypesRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const CACHEABLE_SUPPORTS_METHOD_INTERFACE = 'Symfony\Component\Serializer\Normalizer\CacheableSupportsMethodInterface';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/serializer', '>=7.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace removed CacheableSupportsMethodInterface with getSupportedTypes() method in normalizers', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Serializer\Normalizer\CacheableSupportsMethodInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class TopicNormalizer implements NormalizerInterface, CacheableSupportsMethodInterface
{
    public function hasCacheableSupportsMethod(): bool
    {
        return true;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class TopicNormalizer implements NormalizerInterface
{
    public function getSupportedTypes(?string $format): array
    {
        return ['*' => true];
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
        $hasInterface = \false;
        foreach ($node->implements as $key => $implement) {
            if (!$this->isName($implement, self::CACHEABLE_SUPPORTS_METHOD_INTERFACE)) {
                continue;
            }
            unset($node->implements[$key]);
            $hasInterface = \true;
        }
        if (!$hasInterface) {
            return null;
        }
        $node->implements = array_values($node->implements);
        $hasGetSupportedTypesMethod = $node->getMethod('getSupportedTypes') instanceof ClassMethod;
        foreach ($node->stmts as $key => $stmt) {
            if (!$stmt instanceof ClassMethod) {
                continue;
            }
            if (!$this->isName($stmt, 'hasCacheableSupportsMethod')) {
                continue;
            }
            if ($hasGetSupportedTypesMethod) {
                unset($node->stmts[$key]);
                continue;
            }
            $node->stmts[$key] = $this->createGetSupportedTypesClassMethod($this->resolveIsCacheableExpr($stmt));
        }
        return $node;
    }
    private function resolveIsCacheableExpr(ClassMethod $classMethod): Expr
    {
        $stmts = (array) $classMethod->stmts;
        if (count($stmts) === 1 && $stmts[0] instanceof Return_ && $stmts[0]->expr instanceof Expr) {
            return $stmts[0]->expr;
        }
        // unknown result, so keep supports*() result uncached
        return $this->nodeFactory->createFalse();
    }
    private function createGetSupportedTypesClassMethod(Expr $isCacheableExpr): ClassMethod
    {
        $supportedTypesArray = new Array_([new ArrayItem($isCacheableExpr, new String_('*'))]);
        return new ClassMethod('getSupportedTypes', ['flags' => Modifiers::PUBLIC, 'params' => [new Param(new Variable('format'), null, new NullableType(new Identifier('string')))], 'returnType' => new Identifier('array'), 'stmts' => [new Return_($supportedTypesArray)]]);
    }
}
