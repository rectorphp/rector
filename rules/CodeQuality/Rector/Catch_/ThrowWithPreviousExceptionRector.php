<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\Catch_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeVisitor;
use PHPStan\Reflection\ExtendedParameterReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\TypeCombinator;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Php\PhpVersionProvider;
use Rector\Php80\NodeAnalyzer\ChangedVariableAnalyzer;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\FileNode;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\StaticTypeMapper\Resolver\ClassNameFromObjectTypeResolver;
use Rector\ValueObject\MethodName;
use Rector\ValueObject\PhpVersion;
/**
 * @see \Rector\Tests\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector\ThrowWithPreviousExceptionRectorTest
 */
final class ThrowWithPreviousExceptionRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private PhpVersionProvider $phpVersionProvider;
    /**
     * @readonly
     */
    private ChangedVariableAnalyzer $changedVariableAnalyzer;
    /**
     * @var int
     */
    private const DEFAULT_EXCEPTION_ARGUMENT_POSITION = 2;
    public function __construct(ReflectionProvider $reflectionProvider, BetterNodeFinder $betterNodeFinder, PhpVersionProvider $phpVersionProvider, ChangedVariableAnalyzer $changedVariableAnalyzer)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->phpVersionProvider = $phpVersionProvider;
        $this->changedVariableAnalyzer = $changedVariableAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('When throwing into a catch block, checks that the previous exception is passed to the new throw clause', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        try {
            $someCode = 1;
        } catch (Throwable $throwable) {
            throw new \RuntimeException('ups');
        }
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        try {
            $someCode = 1;
        } catch (Throwable $throwable) {
            throw new \RuntimeException('ups', previous: $throwable);
        }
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
        return [Catch_::class, ClassMethod::class, Function_::class, Closure::class, FileNode::class];
    }
    /**
     * @param Catch_|ClassMethod|Function_|Closure|FileNode $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node instanceof Catch_) {
            if (!$this->refactorNonCapturingCatches($node)) {
                return null;
            }
            return $node;
        }
        if (!$node->var instanceof Variable) {
            return null;
        }
        // the variable can hold another value when thrown
        $variableName = (string) $this->getName($node->var);
        if ($this->changedVariableAnalyzer->isChangedInStmts($node->stmts, $variableName)) {
            return null;
        }
        if (!$this->refactorCatch($node, $node->var)) {
            return null;
        }
        return $node;
    }
    /**
     * Catch without a variable gets $e, numbered when the name is taken
     * @param \PhpParser\Node\Expr\Closure|\PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_|\Rector\PhpParser\Node\FileNode $node
     */
    private function refactorNonCapturingCatches($node): bool
    {
        if ($node->stmts === null) {
            return \false;
        }
        $scopeNodes = $node instanceof FileNode ? $node->stmts : [$node];
        /** @var Catch_[] $catches */
        $catches = $this->betterNodeFinder->findInstancesOfScoped($scopeNodes, Catch_::class);
        $nonCapturingCatches = array_filter($catches, fn(Catch_ $catch): bool => !$catch->var instanceof Variable);
        if ($nonCapturingCatches === []) {
            return \false;
        }
        if ($this->hasHiddenVariableAccess($scopeNodes)) {
            return \false;
        }
        $variableName = $this->resolveFreeVariableName($scopeNodes);
        $hasChanged = \false;
        foreach ($nonCapturingCatches as $nonCapturingCatch) {
            $caughtThrowableVariable = new Variable($variableName);
            if (!$this->refactorCatch($nonCapturingCatch, $caughtThrowableVariable)) {
                continue;
            }
            // own node, a rule looking for uses of the caught variable must not skip them as the catch variable
            $nonCapturingCatch->var = new Variable($variableName);
            $hasChanged = \true;
        }
        return $hasChanged;
    }
    private function refactorCatch(Catch_ $catch, Variable $caughtThrowableVariable): bool
    {
        $isChanged = \false;
        $this->traverseNodesWithCallable($catch->stmts, function (Node $node) use ($caughtThrowableVariable, &$isChanged): ?int {
            // nested catch has its own exception, nested function and class their own scope
            if ($node instanceof Catch_ || $node instanceof FunctionLike || $node instanceof ClassLike) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (!$node instanceof Throw_) {
                return null;
            }
            $result = $this->refactorThrow($node, $caughtThrowableVariable);
            if ($result === null) {
                return null;
            }
            $isChanged = \true;
            return $result;
        });
        return $isChanged;
    }
    /**
     * @param Node[] $nodes
     */
    private function hasHiddenVariableAccess(array $nodes): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($nodes, function (Node $node): bool {
            if ($node instanceof Variable) {
                return !is_string($node->name);
            }
            if ($node instanceof Eval_ || $node instanceof Include_) {
                return \true;
            }
            return $node instanceof FuncCall && $this->isNames($node, ['compact', 'extract', 'get_defined_vars', 'parse_str']);
        });
    }
    /**
     * @param Node[] $nodes
     */
    private function resolveFreeVariableName(array $nodes): string
    {
        $usedVariableNames = [];
        foreach ($this->betterNodeFinder->findInstanceOf($nodes, Variable::class) as $variable) {
            if (is_string($variable->name)) {
                $usedVariableNames[] = $variable->name;
            }
        }
        $variableName = 'e';
        $count = 2;
        while (in_array($variableName, $usedVariableNames, \true)) {
            $variableName = 'e' . $count;
            ++$count;
        }
        return $variableName;
    }
    private function refactorThrow(Throw_ $throw, Variable $caughtThrowableVariable): ?int
    {
        if (!$throw->expr instanceof New_) {
            return null;
        }
        $new = $throw->expr;
        if (!$new->class instanceof Name) {
            return null;
        }
        if ($new->isPartialFunctionApplication()) {
            return null;
        }
        // unpacked arguments can already contain the previous exception
        if (array_any($new->getArgs(), fn(Arg $arg): bool => $arg->unpack)) {
            return null;
        }
        $exceptionArgumentPosition = $this->resolveExceptionArgumentPosition($new->class);
        if ($exceptionArgumentPosition === null) {
            return null;
        }
        // exception is bundled
        if (isset($new->getArgs()[$exceptionArgumentPosition])) {
            return null;
        }
        /** @var Arg|null $messageArgument */
        $messageArgument = $new->args[0] ?? null;
        $shouldUseNamedArguments = $messageArgument instanceof Arg && $messageArgument->name instanceof Identifier;
        $hasCodeParameter = $this->hasParameter($new, 'code');
        $hasCodeArgument = $this->hasArgument($new, 'code');
        if (!isset($new->getArgs()[1]) && (!$hasCodeParameter || $hasCodeArgument)) {
            return null;
        }
        $defaultCodeExpr = null;
        if (!isset($new->getArgs()[1]) && !$this->shouldUseNamedPrevious($new)) {
            // caught code can be a string, e.g. from PDOException, use the default code
            $defaultCodeExpr = $this->resolveDefaultCodeExpr($new);
            if (!$defaultCodeExpr instanceof Expr) {
                return null;
            }
        }
        // positional previous would have to fill the optional parameters before it
        $argCountBeforePrevious = isset($new->getArgs()[1]) ? count($new->getArgs()) : 2;
        if ($exceptionArgumentPosition > $argCountBeforePrevious && !$this->phpVersionProvider->isAtLeastPhpVersion(PhpVersion::PHP_80)) {
            return null;
        }
        $hasChanged = \false;
        $messagePosition = $this->resolveMessagePosition($new);
        if (!isset($new->args[0])) {
            // first parameter has another meaning, e.g. $retryAfter, so it has to be skipped by a named argument
            if ($messagePosition !== 0 && !$this->shouldUseNamedPrevious($new)) {
                return null;
            }
            if ($messagePosition !== null) {
                // get previous message
                $getMessageMethodCall = new MethodCall($caughtThrowableVariable, 'getMessage');
                $new->args[0] = new Arg($getMessageMethodCall, \false, \false, [], $messagePosition === 0 ? null : new Identifier('message'));
            }
            $hasChanged = \true;
        } elseif ($new->args[0] instanceof Arg && $new->args[0]->name instanceof Identifier && $new->args[0]->name->toString() === 'previous' && $this->nodeComparator->areNodesEqual($new->args[0]->value, $caughtThrowableVariable)) {
            if ($messagePosition === null) {
                return null;
            }
            $new->args[0]->name->name = 'message';
            $new->args[0]->value = new MethodCall($caughtThrowableVariable, 'getMessage');
            $hasChanged = \true;
        }
        if (!isset($new->getArgs()[1])) {
            // the caught code belongs to another exception class, keep the new one's own code
            if ($this->shouldUseNamedPrevious($new)) {
                $new->args[] = new Arg($caughtThrowableVariable, \false, \false, [], new Identifier('previous'));
                // null the node, to fix broken format preserving printers, see https://github.com/rectorphp/rector/issues/5576
                $new->setAttribute(AttributeKey::ORIGINAL_NODE, null);
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (!$defaultCodeExpr instanceof Expr) {
                return null;
            }
            $new->args[1] = new Arg($defaultCodeExpr, \false, \false, [], $shouldUseNamedArguments ? new Identifier('code') : null);
            $hasChanged = \true;
        }
        /** @var Arg $arg1 */
        $arg1 = $new->args[1];
        if ($arg1->name instanceof Identifier && $arg1->name->toString() === 'previous') {
            // previous is already passed, code is omitted on purpose
            if (!$hasChanged) {
                return null;
            }
        } elseif ($this->hasParameter($new, 'previous') && !$this->hasArgument($new, 'previous')) {
            if ($shouldUseNamedArguments || $exceptionArgumentPosition > count($new->getArgs())) {
                $new->args[] = new Arg($caughtThrowableVariable, \false, \false, [], new Identifier('previous'));
            } else {
                $new->args[$exceptionArgumentPosition] = new Arg($caughtThrowableVariable);
            }
            $hasChanged = \true;
        } elseif (!$hasChanged) {
            return null;
        }
        // null the node, to fix broken format preserving printers, see https://github.com/rectorphp/rector/issues/5576
        $new->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        // nothing more to add
        return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
    }
    private function shouldUseNamedPrevious(New_ $new): bool
    {
        if (!$this->phpVersionProvider->isAtLeastPhpVersion(PhpVersion::PHP_80)) {
            return \false;
        }
        if (!$this->hasParameter($new, 'previous')) {
            return \false;
        }
        return !$this->hasArgument($new, 'previous');
    }
    private function resolveDefaultCodeExpr(New_ $new): ?Expr
    {
        if (!$new->class instanceof Name) {
            return null;
        }
        foreach ($this->resolveConstructorParameters($new->class) ?? [] as $position => $extendedParameterReflection) {
            if ($extendedParameterReflection->getName() !== 'code') {
                continue;
            }
            // code is filled positionally right after the message
            if ($position !== 1) {
                return null;
            }
            $defaultValueType = $extendedParameterReflection->getDefaultValue();
            if (!$defaultValueType instanceof ConstantIntegerType) {
                return null;
            }
            return new Int_($defaultValueType->getValue());
        }
        return null;
    }
    private function hasParameter(New_ $new, string $parameterName): bool
    {
        return $this->resolveParameterPosition($new, $parameterName) !== null;
    }
    private function resolveParameterPosition(New_ $new, string $parameterName): ?int
    {
        if (!$new->class instanceof Name) {
            return null;
        }
        foreach ($this->resolveConstructorParameters($new->class) ?? [] as $position => $extendedParameterReflection) {
            if ($extendedParameterReflection->getName() === $parameterName) {
                return $position;
            }
        }
        return null;
    }
    /**
     * Parameter that does not accept string, e.g. array $message, cannot get the caught message
     */
    private function resolveMessagePosition(New_ $new): ?int
    {
        $messagePosition = $this->resolveParameterPosition($new, 'message');
        if ($messagePosition === null || !$new->class instanceof Name) {
            return null;
        }
        $constructorParameters = $this->resolveConstructorParameters($new->class) ?? [];
        if ($constructorParameters[$messagePosition]->getType()->isSuperTypeOf(new StringType())->no()) {
            return null;
        }
        return $messagePosition;
    }
    private function hasArgument(New_ $new, string $argumentName): bool
    {
        $found = \false;
        foreach ($new->getArgs() as $arg) {
            if ($arg->name instanceof Identifier && $arg->name->toString() === $argumentName) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function resolveExceptionArgumentPosition(Name $exceptionName): ?int
    {
        $constructorParameters = $this->resolveConstructorParameters($exceptionName);
        if ($constructorParameters === null) {
            return self::DEFAULT_EXCEPTION_ARGUMENT_POSITION;
        }
        foreach ($constructorParameters as $position => $extendedParameterReflection) {
            $parameterType = $extendedParameterReflection->getType();
            $className = ClassNameFromObjectTypeResolver::resolve($extendedParameterReflection->getType());
            $objectType = new ObjectType('Throwable');
            if ($className === null) {
                $parameterType = TypeCombinator::removeNull($parameterType);
                if ($objectType->isSuperTypeOf($parameterType)->yes()) {
                    return $position;
                }
                continue;
            }
            if ($objectType->isSuperTypeOf($parameterType)->no()) {
                continue;
            }
            return $position;
        }
        return null;
    }
    /**
     * @return ExtendedParameterReflection[]|null
     */
    private function resolveConstructorParameters(Name $name): ?array
    {
        $className = $this->getName($name);
        if ($className === null || !$this->reflectionProvider->hasClass($className)) {
            return null;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        if (!$classReflection->hasMethod(MethodName::CONSTRUCT)) {
            return null;
        }
        return ParametersAcceptorSelector::combineAcceptors($classReflection->getConstructor()->getVariants())->getParameters();
    }
}
