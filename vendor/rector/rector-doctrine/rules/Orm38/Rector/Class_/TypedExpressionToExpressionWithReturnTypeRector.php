<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm38\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/orm/blob/3.8.x/UPGRADE.md#deprecated-doctrineormqueryasttypedexpression
 * @see \Rector\Doctrine\Tests\Orm38\Rector\Class_\TypedExpressionToExpressionWithReturnTypeRector\TypedExpressionToExpressionWithReturnTypeRectorTest
 */
final class TypedExpressionToExpressionWithReturnTypeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var string
     */
    private const TYPED_EXPRESSION = 'Doctrine\ORM\Query\AST\TypedExpression';
    /**
     * @var string
     */
    private const EXPRESSION_WITH_RETURN_TYPE = 'Doctrine\ORM\Query\AST\ExpressionWithReturnType';
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change deprecated TypedExpression to ExpressionWithReturnType, returning the DBAL type name instead of the Type instance', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\TypedExpression;

class MyFunction extends FunctionNode implements TypedExpression
{
    public function getReturnType(): Type
    {
        return Type::getType(Types::INTEGER);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;

class MyFunction extends FunctionNode implements \Doctrine\ORM\Query\AST\ExpressionWithReturnType
{
    public function getReturnTypeName(): string
    {
        return Types::INTEGER;
    }
}
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=3.8 <6.0');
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
        if ($node->isAbstract()) {
            return null;
        }
        $typedExpressionKey = null;
        foreach ($node->implements as $key => $implement) {
            if ($this->isName($implement, self::EXPRESSION_WITH_RETURN_TYPE)) {
                return null;
            }
            if ($this->isName($implement, self::TYPED_EXPRESSION)) {
                $typedExpressionKey = $key;
            }
        }
        if ($typedExpressionKey === null) {
            return null;
        }
        if ($node->getMethod('getReturnTypeName') instanceof ClassMethod) {
            return null;
        }
        $classMethod = $node->getMethod('getReturnType');
        if (!$classMethod instanceof ClassMethod) {
            return null;
        }
        $typeNameExpr = $this->matchReturnTypeGetTypeArg($classMethod);
        if (!$typeNameExpr instanceof Expr) {
            return null;
        }
        if ($this->hasGetReturnTypeCall($node)) {
            return null;
        }
        $node->implements[$typedExpressionKey] = new FullyQualified(self::EXPRESSION_WITH_RETURN_TYPE);
        $classMethod->name = new Identifier('getReturnTypeName');
        $classMethod->returnType = new Identifier('string');
        $classMethod->stmts = [new Return_($typeNameExpr)];
        return $node;
    }
    private function matchReturnTypeGetTypeArg(ClassMethod $classMethod): ?Expr
    {
        if ($classMethod->stmts === null || count($classMethod->stmts) !== 1) {
            return null;
        }
        $onlyStmt = $classMethod->stmts[0];
        if (!$onlyStmt instanceof Return_ || !$onlyStmt->expr instanceof StaticCall) {
            return null;
        }
        $staticCall = $onlyStmt->expr;
        if (!$this->isName($staticCall->class, 'Doctrine\DBAL\Types\Type')) {
            return null;
        }
        if (!$this->isName($staticCall->name, 'getType') || $staticCall->isPartialFunctionApplication()) {
            return null;
        }
        if (count($staticCall->args) !== 1) {
            return null;
        }
        $arg = $staticCall->args[0];
        if (!$arg instanceof Arg || $arg->unpack) {
            return null;
        }
        return $arg->value;
    }
    private function hasGetReturnTypeCall(Class_ $class): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($class->stmts, fn(Node $node): bool => ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall) && $this->isName($node->name, 'getReturnType'));
    }
}
