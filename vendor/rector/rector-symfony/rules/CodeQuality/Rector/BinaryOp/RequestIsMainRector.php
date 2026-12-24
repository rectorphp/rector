<?php

declare (strict_types=1);
namespace Rector\Symfony\CodeQuality\Rector\BinaryOp;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Enum\SymfonyClass;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Symfony\Tests\CodeQuality\Rector\BinaryOp\RequestIsMainRector\RequestIsMainRectorTest
 */
final class RequestIsMainRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        // isMainRequest()/MAIN_REQUEST added in Symfony 5.3
        return new ComposerPackageConstraint('symfony/http-kernel', '>=5.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Turns status code numbers to constants', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernel;

class SomeController
{
    public function index(Request $request): bool
    {
        return $request->getRequestType() === HttpKernel::MASTER_REQUEST;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernel;

class SomeController
{
    public function index(Request $request): bool
    {
        return $request->isMasterRequestType();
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
        return [Identical::class, Equal::class];
    }
    /**
     * @param Identical|Equal $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->left instanceof MethodCall) {
            return null;
        }
        $methodCall = $node->left;
        if (!$this->isRequestGetRequestType($methodCall)) {
            return null;
        }
        if (!$this->isHttpKernelMainRequestClassConstFetch($node->right)) {
            return null;
        }
        $requestClassReflection = $this->reflectionProvider->getClass(SymfonyClass::REQUEST);
        $methodName = $requestClassReflection->hasMethod('isMainRequest') ? 'isMainRequest' : 'isMasterRequest';
        return new MethodCall($methodCall->var, $methodName);
    }
    private function isRequestGetRequestType(MethodCall $methodCall): bool
    {
        if (!$this->isName($methodCall->name, 'getRequestType')) {
            return \false;
        }
        return $this->isObjectType($methodCall->var, new ObjectType(SymfonyClass::REQUEST));
    }
    private function isHttpKernelMainRequestClassConstFetch(Expr $expr): bool
    {
        if (!$expr instanceof ClassConstFetch) {
            return \false;
        }
        if (!$this->isNames($expr->class, [SymfonyClass::HTTP_KERNEL_INTERFACE, SymfonyClass::HTTP_KERNEL])) {
            return \false;
        }
        return $this->isNames($expr->name, ['MASTER_REQUEST', 'MAIN_REQUEST']);
    }
}
