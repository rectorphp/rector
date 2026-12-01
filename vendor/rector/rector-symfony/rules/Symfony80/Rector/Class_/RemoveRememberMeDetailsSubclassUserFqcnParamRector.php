<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Type\ObjectType;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/7.4/UPGRADE-7.4.md#security
 * @see \Rector\Symfony\Tests\Symfony80\Rector\Class_\RemoveRememberMeDetailsSubclassUserFqcnParamRector\RemoveRememberMeDetailsSubclassUserFqcnParamRectorTest
 */
final class RemoveRememberMeDetailsSubclassUserFqcnParamRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/security-http', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated user FQCN first parameter from RememberMeDetails subclass constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

final class CustomRememberMeDetails extends RememberMeDetails
{
    public function __construct(string $userFqcn, string $userIdentifier, int $expires, string $value)
    {
        parent::__construct($userFqcn, $userIdentifier, $expires, $value);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

final class CustomRememberMeDetails extends RememberMeDetails
{
    public function __construct(string $userIdentifier, int $expires, string $value)
    {
        parent::__construct($userIdentifier, $expires, $value);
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
        if (!$node->extends instanceof Name) {
            return null;
        }
        if (!$this->isObjectType($node, new ObjectType('Symfony\Component\Security\Http\RememberMe\RememberMeDetails'))) {
            return null;
        }
        $constructClassMethod = $node->getMethod('__construct');
        if (!$constructClassMethod instanceof ClassMethod || count($constructClassMethod->params) <= 3) {
            return null;
        }
        $firstParam = $constructClassMethod->params[0];
        if ($firstParam->isPromoted() || $firstParam->variadic || $firstParam->byRef) {
            return null;
        }
        if (!$firstParam->var instanceof Variable || !is_string($firstParam->var->name)) {
            return null;
        }
        $paramName = $firstParam->var->name;
        $parentConstructStaticCall = $this->findParentConstructStaticCall($constructClassMethod);
        if (!$parentConstructStaticCall instanceof StaticCall || count($parentConstructStaticCall->args) <= 3) {
            return null;
        }
        foreach ($parentConstructStaticCall->args as $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }
        }
        $firstArg = $parentConstructStaticCall->args[0];
        if (!$firstArg->value instanceof Variable || !$this->isName($firstArg->value, $paramName)) {
            return null;
        }
        // the param must be used only to pass it to the parent constructor
        $paramVariables = $this->betterNodeFinder->find((array) $constructClassMethod->stmts, fn(Node $subNode): bool => $subNode instanceof Variable && $this->isName($subNode, $paramName));
        if (count($paramVariables) !== 1) {
            return null;
        }
        array_shift($constructClassMethod->params);
        $parentConstructStaticCall->args = array_slice($parentConstructStaticCall->args, 1, 3);
        return $node;
    }
    private function findParentConstructStaticCall(ClassMethod $classMethod): ?StaticCall
    {
        foreach ((array) $classMethod->stmts as $stmt) {
            if (!$stmt instanceof Expression || !$stmt->expr instanceof StaticCall) {
                continue;
            }
            $staticCall = $stmt->expr;
            if (!$staticCall->class instanceof Name || $staticCall->class->toString() !== 'parent') {
                continue;
            }
            if (!$this->isName($staticCall->name, '__construct')) {
                continue;
            }
            return $staticCall;
        }
        return null;
    }
}
