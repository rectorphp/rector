<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\StaticCall;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use Rector\PHPStan\ScopeFetcher;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\StaticCall\RequestStaticValidateToInjectRector\RequestStaticValidateToInjectRectorTest;
/**
 * @changelog https://github.com/laravel/framework/pull/27276
 *
 * @see RequestStaticValidateToInjectRectorTest
 */
final class RequestStaticValidateToInjectRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @var ObjectType[]
     * @readonly
     */
    private array $requestObjectTypes;
    public function __construct(ReflectionResolver $reflectionResolver)
    {
        $this->reflectionResolver = $reflectionResolver;
        $this->requestObjectTypes = [new ObjectType('Illuminate\Http\Request'), new ObjectType('Request')];
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change static validate() method to $request->validate()', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Http\Request;

class SomeClass
{
    public function store()
    {
        $validatedData = Request::validate(['some_attribute' => 'required']);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Http\Request;

class SomeClass
{
    public function store(\Illuminate\Http\Request $request)
    {
        $validatedData = $request->validate(['some_attribute' => 'required']);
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
        return [ClassMethod::class];
    }
    /**
     * @param  ClassMethod  $node
     */
    public function refactor(Node $node): ?Node
    {
        $scope = ScopeFetcher::fetch($node);
        $hasChanged = \false;
        /** @var ClassMethod $node */
        $this->traverseNodesWithCallable((array) $node->stmts, function (Node $subNode) use ($node, $scope, &$hasChanged): ?Node {
            if (!$subNode instanceof StaticCall && !$subNode instanceof FuncCall) {
                return null;
            }
            if ($this->shouldSkip($node, $subNode, $scope)) {
                return null;
            }
            $hasChanged = \true;
            $requestParam = $this->addRequestParameterIfMissing($node, new ObjectType('Illuminate\Http\Request'));
            $methodName = $this->getName($subNode->name);
            if ($methodName === null) {
                return null;
            }
            if ($subNode instanceof FuncCall) {
                if ($subNode->args === []) {
                    return $requestParam->var;
                }
                $methodName = 'input';
            }
            return new MethodCall($requestParam->var, new Identifier($methodName), $subNode->args);
        });
        if ($hasChanged) {
            return $node;
        }
        return null;
    }
    /**
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function shouldSkip(ClassMethod $classMethod, $node, Scope $scope): bool
    {
        $classReflection = $scope->getClassReflection();
        if (!$classReflection instanceof ClassReflection || !$classReflection->isClass()) {
            return \true;
        }
        // test methods cannot receive injected parameters
        if ($classReflection->is('RectorPrefix202612\PHPUnit\Framework\TestCase')) {
            return \true;
        }
        if ($node instanceof StaticCall) {
            return !$this->nodeTypeResolver->isObjectTypes($node->class, $this->requestObjectTypes) || !$this->isName($node->name, 'validate');
        }
        $classMethodReflection = $this->reflectionResolver->resolveMethodReflectionFromClassMethod($classMethod, $scope);
        $classMethodNamespaceName = ($nullsafeVariable1 = ($nullsafeVariable2 = ($nullsafeVariable3 = $classMethodReflection) ? $nullsafeVariable3->getPrototype() : null) ? $nullsafeVariable2->getDeclaringClass() : null) ? $nullsafeVariable1->getName() : null;
        if ($classMethodNamespaceName !== $classReflection->getName()) {
            return \true;
        }
        return !$this->isName($node, 'request');
    }
    private function addRequestParameterIfMissing(ClassMethod $classMethod, ObjectType $objectType): Param
    {
        foreach ($classMethod->params as $paramNode) {
            if (!$this->nodeTypeResolver->isObjectType($paramNode, $objectType)) {
                continue;
            }
            return $paramNode;
        }
        $classMethod->params[] = $paramNode = new Param(new Variable('request'), null, new FullyQualified($objectType->getClassName()));
        return $paramNode;
    }
}
