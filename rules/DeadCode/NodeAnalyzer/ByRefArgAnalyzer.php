<?php

declare (strict_types=1);
namespace Rector\DeadCode\NodeAnalyzer;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\Reflection\ReflectionResolver;
use Rector\StaticTypeMapper\Resolver\ClassNameFromObjectTypeResolver;
final class ByRefArgAnalyzer
{
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    public function __construct(NodeNameResolver $nodeNameResolver, NodeTypeResolver $nodeTypeResolver, ReflectionResolver $reflectionResolver)
    {
        $this->nodeNameResolver = $nodeNameResolver;
        $this->nodeTypeResolver = $nodeTypeResolver;
        $this->reflectionResolver = $reflectionResolver;
    }
    /**
     * The callee can keep the reference and read the variable later, e.g. $statement->bindParam(':id', $id)
     *
     * @param CallLike[] $callLikes
     */
    public function isPassedByReference(array $callLikes, string $variableName): bool
    {
        $found = \false;
        foreach ($callLikes as $callLike) {
            if ($this->isByRefArgOfCall($callLike, $variableName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function isByRefArgOfCall(CallLike $callLike, string $variableName): bool
    {
        if ($callLike->isPartialFunctionApplication()) {
            return \false;
        }
        foreach ($callLike->getArgs() as $position => $arg) {
            if (!$arg->value instanceof Variable || !$this->nodeNameResolver->isName($arg->value, $variableName)) {
                continue;
            }
            if ($this->isMysqliBoundParam($callLike, $position)) {
                return \true;
            }
            $functionLikeReflection = $this->resolveFunctionLikeReflection($callLike);
            if ($functionLikeReflection === null) {
                return \false;
            }
            $parameterReflections = ParametersAcceptorSelector::combineAcceptors($functionLikeReflection->getVariants())->getParameters();
            $parameterReflection = $this->matchParameterReflection($arg, $position, $parameterReflections);
            if ($parameterReflection instanceof ParameterReflection && $parameterReflection->passedByReference()->yes()) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * @return \PHPStan\Reflection\FunctionReflection|\PHPStan\Reflection\MethodReflection|null
     */
    private function resolveFunctionLikeReflection(CallLike $callLike)
    {
        if (!$callLike instanceof MethodCall && !$callLike instanceof NullsafeMethodCall) {
            return $this->reflectionResolver->resolveFunctionLikeReflectionFromCall($callLike);
        }
        $className = ClassNameFromObjectTypeResolver::resolve($this->resolveCallerType($callLike));
        $methodName = $this->nodeNameResolver->getName($callLike->name);
        if ($className === null || $methodName === null) {
            return null;
        }
        return $this->reflectionResolver->resolveMethodReflection($className, $methodName, $callLike->getAttribute(AttributeKey::SCOPE));
    }
    /**
     * Without null and false, e.g. ?PDOStatement, or mysqli_stmt|false returned by mysqli::prepare()
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\NullsafeMethodCall $methodCall
     */
    private function resolveCallerType($methodCall): Type
    {
        return TypeCombinator::removeFalsey($this->nodeTypeResolver->getType($methodCall->var));
    }
    /**
     * PHPStan does not declare these parameters by reference
     */
    private function isMysqliBoundParam(CallLike $callLike, int $position): bool
    {
        if ($callLike instanceof MethodCall || $callLike instanceof NullsafeMethodCall) {
            return $position >= 1 && $this->nodeNameResolver->isName($callLike->name, 'bind_param') && (new ObjectType('mysqli_stmt'))->isSuperTypeOf($this->resolveCallerType($callLike))->yes();
        }
        return $callLike instanceof FuncCall && $position >= 2 && $this->nodeNameResolver->isName($callLike, 'mysqli_stmt_bind_param');
    }
    /**
     * @param ParameterReflection[] $parameterReflections
     */
    private function matchParameterReflection(Arg $arg, int $position, array $parameterReflections): ?ParameterReflection
    {
        // named arg can be in any order
        if ($arg->name instanceof Identifier) {
            $argName = $arg->name->toString();
            $found = null;
            foreach ($parameterReflections as $parameterReflection) {
                if ($parameterReflection->getName() === $argName) {
                    $found = $parameterReflection;
                    break;
                }
            }
            return $found;
        }
        if (isset($parameterReflections[$position])) {
            return $parameterReflections[$position];
        }
        // extra args go to the variadic param, e.g. mysqli_stmt::bind_param()
        $lastParameterReflection = end($parameterReflections);
        if ($lastParameterReflection instanceof ParameterReflection && $lastParameterReflection->isVariadic()) {
            return $lastParameterReflection;
        }
        return null;
    }
}
