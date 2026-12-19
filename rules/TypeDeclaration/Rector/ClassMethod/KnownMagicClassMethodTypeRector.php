<?php

declare (strict_types=1);
namespace Rector\TypeDeclaration\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\Php\PhpVersionProvider;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\TypeDeclaration\TypeInferer\SilentVoidResolver;
use Rector\ValueObject\MethodName;
use Rector\ValueObject\PhpVersion;
use Rector\VendorLocker\ParentClassMethodTypeOverrideGuard;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\TypeDeclaration\Rector\ClassMethod\KnownMagicClassMethodTypeRector\KnownMagicClassMethodTypeRectorTest
 *
 * @see https://www.php.net/manual/en/language.oop5.overloading.php#object.call
 */
final class KnownMagicClassMethodTypeRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private ParentClassMethodTypeOverrideGuard $parentClassMethodTypeOverrideGuard;
    /**
     * @readonly
     */
    private PhpVersionProvider $phpVersionProvider;
    /**
     * @readonly
     */
    private SilentVoidResolver $silentVoidResolver;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(ParentClassMethodTypeOverrideGuard $parentClassMethodTypeOverrideGuard, PhpVersionProvider $phpVersionProvider, SilentVoidResolver $silentVoidResolver, BetterNodeFinder $betterNodeFinder)
    {
        $this->parentClassMethodTypeOverrideGuard = $parentClassMethodTypeOverrideGuard;
        $this->phpVersionProvider = $phpVersionProvider;
        $this->silentVoidResolver = $silentVoidResolver;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add known magic methods parameter and return type declarations', [new CodeSample(<<<'CODE_SAMPLE'
final class SomeClass
{
    public function __call($method, $args)
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeClass
{
    public function __call(string $method, array $args)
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
    public function refactor(Node $node): ?Node
    {
        $hasChanged = \false;
        foreach ($node->getMethods() as $classMethod) {
            if (!$classMethod->isMagic()) {
                continue;
            }
            if (!$this->isNames($classMethod, [MethodName::CALL, MethodName::CALL_STATIC, MethodName::__SET, MethodName::__GET, MethodName::ISSET, MethodName::UNSET])) {
                continue;
            }
            if ($this->parentClassMethodTypeOverrideGuard->hasParentClassMethod($classMethod)) {
                continue;
            }
            if ($this->isNames($classMethod, [MethodName::CALL, MethodName::CALL_STATIC])) {
                $secondParam = $classMethod->getParams()[1];
                if (!$secondParam->type instanceof Node) {
                    $secondParam->type = new Name('array');
                    $hasChanged = \true;
                }
            }
            // first arg string, shared by all handled magic methods
            $firstParam = $classMethod->getParams()[0];
            if (!$firstParam->type instanceof Node) {
                $firstParam->type = new Identifier('string');
                $hasChanged = \true;
            }
            if ($this->isName($classMethod, MethodName::__GET) && $this->shouldAddMixedReturnType($classMethod)) {
                $classMethod->returnType = new Identifier('mixed');
                $hasChanged = \true;
            }
            if ($this->isName($classMethod, MethodName::__SET) && $this->phpVersionProvider->isAtLeastPhpVersion(PhpVersion::PHP_80)) {
                $secondParam = $classMethod->getParams()[1];
                if (!$secondParam->type instanceof Node) {
                    $secondParam->type = new Identifier('mixed');
                    $hasChanged = \true;
                }
            }
        }
        if ($hasChanged) {
            return $node;
        }
        return null;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_70;
    }
    private function shouldAddMixedReturnType(ClassMethod $classMethod): bool
    {
        if ($classMethod->returnType instanceof Node) {
            return \false;
        }
        if (!$this->phpVersionProvider->isAtLeastPhpVersion(PhpVersion::PHP_80)) {
            return \false;
        }
        if ($classMethod->stmts === null) {
            return \true;
        }
        // bare "return;" is a compile error with mixed return type
        foreach ($this->betterNodeFinder->findReturnsScoped($classMethod) as $return) {
            if (!$return->expr instanceof Expr) {
                return \false;
            }
        }
        // mixed requires a returned value, so the method must not end without one
        return !$this->silentVoidResolver->hasSilentVoid($classMethod);
    }
}
