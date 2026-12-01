<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Reflection\ReflectionProvider;
use Rector\PhpParser\AstResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Symfony80\NodeAnalyzer\RememberMeDetailsConstructorAnalyzer;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#security
 * @see \Rector\Symfony\Tests\Symfony80\Rector\New_\RemoveRememberMeDetailsUserFqcnArgumentRector\RemoveRememberMeDetailsUserFqcnArgumentRectorTest
 */
final class RemoveRememberMeDetailsUserFqcnArgumentRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private AstResolver $astResolver;
    /**
     * @readonly
     */
    private RememberMeDetailsConstructorAnalyzer $rememberMeDetailsConstructorAnalyzer;
    /**
     * @var string
     */
    private const REMEMBER_ME_DETAILS_CLASS = 'Symfony\Component\Security\Http\RememberMe\RememberMeDetails';
    public function __construct(ReflectionProvider $reflectionProvider, AstResolver $astResolver, RememberMeDetailsConstructorAnalyzer $rememberMeDetailsConstructorAnalyzer)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->astResolver = $astResolver;
        $this->rememberMeDetailsConstructorAnalyzer = $rememberMeDetailsConstructorAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/security-http', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated user FQCN first argument of RememberMeDetails constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

$details = new RememberMeDetails(User::class, 'john', $expires, $value);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

$details = new RememberMeDetails('john', $expires, $value);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [New_::class];
    }
    /**
     * @param New_ $node
     */
    public function refactor(Node $node): ?New_
    {
        // the old signature has the user class as an extra first argument
        if (count($node->args) <= 3) {
            return null;
        }
        foreach ($node->args as $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }
        }
        if ($this->isName($node->class, self::REMEMBER_ME_DETAILS_CLASS)) {
            $node->args = array_slice($node->args, 1, 3);
            return $node;
        }
        if (!$this->isSubclassCallWithUserFqcnArg($node)) {
            return null;
        }
        $node->args = array_slice($node->args, 1);
        return $node;
    }
    private function isSubclassCallWithUserFqcnArg(New_ $new): bool
    {
        if (!$new->class instanceof Name) {
            return \false;
        }
        $className = $this->getName($new->class);
        if ($className === null || !$this->reflectionProvider->hasClass($className)) {
            return \false;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        if (!$classReflection->is(self::REMEMBER_ME_DETAILS_CLASS) || !$classReflection->hasConstructor()) {
            return \false;
        }
        $constructorReflection = $classReflection->getConstructor();
        // constructor is inherited from RememberMeDetails itself
        if ($constructorReflection->getDeclaringClass()->getName() === self::REMEMBER_ME_DETAILS_CLASS) {
            return \true;
        }
        // read the constructor from source, as reflection can be outdated in the same run
        $constructClassMethod = $this->astResolver->resolveClassMethodFromMethodReflection($constructorReflection);
        if (!$constructClassMethod instanceof ClassMethod) {
            return \false;
        }
        // constructor already migrated to the new 3 params signature
        if (count($constructClassMethod->params) === 3 && count($new->args) === 4) {
            $found = \true;
            foreach ($constructClassMethod->params as $param) {
                if (!!$param->variadic) {
                    $found = \false;
                    break;
                }
            }
            return $found;
        }
        // constructor with old signature, to be migrated by RemoveRememberMeDetailsSubclassUserFqcnParamRector
        $parentConstructStaticCall = $this->rememberMeDetailsConstructorAnalyzer->matchUserFqcnParentConstructStaticCall($constructClassMethod);
        return $parentConstructStaticCall instanceof StaticCall && count($new->args) === count($constructClassMethod->params);
    }
}
