<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit120\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\Enum\PHPUnitClassName;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * The IsType constraint accepts only the NativeType enum since PHPUnit 12.0
 *
 * @see https://github.com/sebastianbergmann/phpunit/blob/12.0.0/src/Framework/Constraint/Type/IsType.php
 *
 * @see \Rector\PHPUnit\Tests\PHPUnit120\Rector\New_\IsTypeStringToNativeTypeEnumRector\IsTypeStringToNativeTypeEnumRectorTest
 */
final class IsTypeStringToNativeTypeEnumRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var array<string, string>
     */
    private const TYPE_VALUE_TO_ENUM_CASE = ['array' => 'Array', 'bool' => 'Bool', 'boolean' => 'Bool', 'callable' => 'Callable', 'double' => 'Float', 'float' => 'Float', 'int' => 'Int', 'integer' => 'Int', 'iterable' => 'Iterable', 'null' => 'Null', 'numeric' => 'Numeric', 'object' => 'Object', 'real' => 'Float', 'resource' => 'Resource', 'resource (closed)' => 'ClosedResource', 'scalar' => 'Scalar', 'string' => 'String'];
    /**
     * The IsType::TYPE_* constants were removed in PHPUnit 12.0
     *
     * @var array<string, string>
     */
    private const TYPE_CONSTANT_TO_ENUM_CASE = ['TYPE_ARRAY' => 'Array', 'TYPE_BOOL' => 'Bool', 'TYPE_CALLABLE' => 'Callable', 'TYPE_CLOSED_RESOURCE' => 'ClosedResource', 'TYPE_FLOAT' => 'Float', 'TYPE_INT' => 'Int', 'TYPE_ITERABLE' => 'Iterable', 'TYPE_NULL' => 'Null', 'TYPE_NUMERIC' => 'Numeric', 'TYPE_OBJECT' => 'Object', 'TYPE_RESOURCE' => 'Resource', 'TYPE_SCALAR' => 'Scalar', 'TYPE_STRING' => 'String'];
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=12.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change string type in `new IsType()` constraint to `NativeType` enum', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\Constraint\IsType;
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test(string $type): void
    {
        $this->assertThat(100, new IsType('int'));
        $this->assertThat(100, new IsType($type));
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\Constraint\IsType;
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test(string $type): void
    {
        $this->assertThat(100, new IsType(\PHPUnit\Framework\NativeType::Int));
        $this->assertThat(100, new IsType(\PHPUnit\Framework\NativeType::from($type)));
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
        return [New_::class, ClassMethod::class, Function_::class, Closure::class];
    }
    /**
     * @param New_|ClassMethod|Function_|Closure $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof New_) {
            return $this->refactorNew($node);
        }
        return $this->refactorVariablesWithAssignedString($node);
    }
    private function refactorNew(New_ $new): ?New_
    {
        $typeArg = $this->matchIsTypeArg($new);
        if (!$typeArg instanceof Arg) {
            return null;
        }
        $enumExpr = $this->createEnumExpr($typeArg->value);
        if (!$enumExpr instanceof Expr) {
            return null;
        }
        $typeArg->value = $enumExpr;
        return $new;
    }
    /**
     * The type of variable can be unknown, but an assigned string in the same scope tells it is not an enum
     * @param \PhpParser\Node\Expr\Closure|\PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_ $functionLike
     */
    private function refactorVariablesWithAssignedString($functionLike): ?Node
    {
        $hasChanged = \false;
        foreach ($this->betterNodeFinder->findInstancesOfInFunctionLikeScoped($functionLike, New_::class) as $new) {
            $typeArg = $this->matchIsTypeArg($new);
            if (!$typeArg instanceof Arg || !$typeArg->value instanceof Variable) {
                continue;
            }
            if (!$this->hasAssignedString($functionLike, $typeArg->value)) {
                continue;
            }
            $typeArg->value = $this->createFromCall($typeArg->value);
            $hasChanged = \true;
        }
        return $hasChanged ? $functionLike : null;
    }
    /**
     * @param \PhpParser\Node\Expr\Closure|\PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_ $functionLike
     */
    private function hasAssignedString($functionLike, Variable $variable): bool
    {
        $assigns = $this->betterNodeFinder->findInstancesOfInFunctionLikeScoped($functionLike, Assign::class);
        $found = \false;
        foreach ($assigns as $assign) {
            if ($this->nodeComparator->areNodesEqual($assign->var, $variable) && $this->getType($assign->expr)->isString()->yes()) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function matchIsTypeArg(New_ $new): ?Arg
    {
        if (!$this->isName($new->class, PHPUnitClassName::IS_TYPE)) {
            return null;
        }
        $typeArg = $new->getArg('type', 0);
        if (!$typeArg instanceof Arg || $typeArg->unpack) {
            return null;
        }
        return $typeArg;
    }
    private function createEnumExpr(Expr $expr): ?Expr
    {
        if ($expr instanceof String_) {
            // unknown type fails in every PHPUnit version
            $enumCase = self::TYPE_VALUE_TO_ENUM_CASE[$expr->value] ?? null;
            return $enumCase === null ? null : $this->createEnumCase($enumCase);
        }
        if ($expr instanceof ClassConstFetch && $this->isName($expr->class, PHPUnitClassName::IS_TYPE)) {
            $enumCase = self::TYPE_CONSTANT_TO_ENUM_CASE[(string) $this->getName($expr->name)] ?? null;
            return $enumCase === null ? null : $this->createEnumCase($enumCase);
        }
        if ($this->getType($expr)->isString()->yes()) {
            return $this->createFromCall($expr);
        }
        return null;
    }
    private function createEnumCase(string $enumCase): ClassConstFetch
    {
        return $this->nodeFactory->createClassConstFetch(PHPUnitClassName::NATIVE_TYPE, $enumCase);
    }
    private function createFromCall(Expr $expr): StaticCall
    {
        return $this->nodeFactory->createStaticCall(PHPUnitClassName::NATIVE_TYPE, 'from', [$expr]);
    }
}
