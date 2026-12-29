<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\BooleanNot;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Token;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use PHPStan\Type\UnionType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\QueryBuilderAnalyzer;
use RectorLaravel\Tests\Rector\BooleanNot\AvoidNegatedQueryExistsOrDoesntExistRector\AvoidNegatedQueryExistsOrDoesntExistRectorTest;
/**
 * @see AvoidNegatedQueryExistsOrDoesntExistRectorTest
 */
final class AvoidNegatedQueryExistsOrDoesntExistRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private QueryBuilderAnalyzer $queryBuilderAnalyzer;
    /**
     * @var string
     */
    private const QUERY_BUILDER = 'Illuminate\Database\Query\Builder';
    /**
     * @var array<string, string>
     */
    private const OPPOSITE_METHODS = ['doesntExist' => 'exists', 'exists' => 'doesntExist'];
    public function __construct(QueryBuilderAnalyzer $queryBuilderAnalyzer)
    {
        $this->queryBuilderAnalyzer = $queryBuilderAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Convert negated query calls to `exists` to `doesntExist`, or vice versa.', [new CodeSample(<<<'CODE_SAMPLE'
! $user->posts()->where('published', true)->exists();
! User::query()->where('email', $email)->doesntExist();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$user->posts()->where('published', true)->doesntExist();
User::query()->where('email', $email)->exists();
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=5.6');
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [BooleanNot::class];
    }
    /**
     * @param  BooleanNot  $node
     * @return \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall|null
     */
    public function refactor(Node $node)
    {
        $negatedNot = $node->expr instanceof BooleanNot ? $node->expr : null;
        $queryCall = $this->matchQueryCall($negatedNot instanceof BooleanNot ? $negatedNot->expr : $node->expr);
        if ($queryCall === null || !$queryCall->name instanceof Identifier || $this->hasCommentAroundCall($node, $queryCall)) {
            return null;
        }
        // both methods return a bool, so a double negation is the call itself
        if ($negatedNot instanceof BooleanNot) {
            return $queryCall;
        }
        $queryCall->name = new Identifier(self::OPPOSITE_METHODS[$queryCall->name->toString()]);
        return $queryCall;
    }
    /**
     * Comments between the negation and the call would be removed together with the negation.
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $queryCall
     */
    private function hasCommentAroundCall(BooleanNot $booleanNot, $queryCall): bool
    {
        // another rule created one of the nodes, so there are no tokens to check until the next pass
        if ($booleanNot->getStartTokenPos() < 0 || $queryCall->getStartTokenPos() < 0) {
            return \true;
        }
        $oldTokens = $this->getFile()->getOldTokens();
        $tokensAroundCall = array_merge(array_slice($oldTokens, $booleanNot->getStartTokenPos(), $queryCall->getStartTokenPos() - $booleanNot->getStartTokenPos()), array_slice($oldTokens, $queryCall->getEndTokenPos() + 1, $booleanNot->getEndTokenPos() - $queryCall->getEndTokenPos()));
        $found = \false;
        foreach ($tokensAroundCall as $token) {
            if ($token->isIgnorable() && trim($token->text) !== '') {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * @return \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall|null
     */
    private function matchQueryCall(Expr $expr)
    {
        if (!$expr instanceof MethodCall && !$expr instanceof StaticCall) {
            return null;
        }
        if (!$expr->name instanceof Identifier || !isset(self::OPPOSITE_METHODS[$expr->name->toString()])) {
            return null;
        }
        if ($expr->isFirstClassCallable() || $expr->getArgs() !== []) {
            return null;
        }
        $isQuery = $expr instanceof StaticCall ? $this->isModelQuery($expr) : $this->isQueryObject($expr->var);
        return $isQuery ? $expr : null;
    }
    private function isModelQuery(StaticCall $staticCall): bool
    {
        if (!$this->queryBuilderAnalyzer->isProxyCall($staticCall)) {
            return \false;
        }
        $modelReflections = $this->getType($staticCall->class)->getObjectClassReflections();
        return !$this->overridesExistenceMethod($modelReflections) && !$this->overridesExistenceMethod($this->resolveCustomBuilderReflections($modelReflections));
    }
    /**
     * @param  ClassReflection[]  $modelReflections
     * @return ClassReflection[]
     */
    private function resolveCustomBuilderReflections(array $modelReflections): array
    {
        $builderReflections = [];
        foreach ($modelReflections as $modelReflection) {
            if (!$modelReflection->hasNativeMethod('newEloquentBuilder')) {
                continue;
            }
            foreach ($modelReflection->getNativeMethod('newEloquentBuilder')->getVariants() as $variant) {
                $builderReflections = array_merge($builderReflections, $variant->getReturnType()->getObjectClassReflections());
            }
        }
        return $builderReflections;
    }
    private function isQueryObject(Expr $expr): bool
    {
        if ($this->hasNullsafeCall($expr)) {
            return \false;
        }
        $queryType = new UnionType([new ObjectType('Illuminate\Database\Eloquent\Builder'), new ObjectType('Illuminate\Database\Eloquent\Relations\Relation'), new ObjectType(self::QUERY_BUILDER)]);
        $type = $this->getType($expr);
        $classReflections = $type->getObjectClassReflections();
        return $classReflections !== [] && $queryType->isSuperTypeOf($type)->yes() && !$this->overridesExistenceMethod($classReflections);
    }
    /**
     * A nullsafe call short-circuits the whole chain to null, and the negation turns that into true.
     */
    private function hasNullsafeCall(Expr $expr): bool
    {
        while ($expr instanceof MethodCall || $expr instanceof PropertyFetch || $expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }
        return $expr instanceof NullsafeMethodCall || $expr instanceof NullsafePropertyFetch;
    }
    /**
     * An overridden method may no longer be the opposite of the other one.
     *
     * @param  ClassReflection[]  $classReflections
     */
    private function overridesExistenceMethod(array $classReflections): bool
    {
        foreach ($classReflections as $classReflection) {
            foreach (array_keys(self::OPPOSITE_METHODS) as $methodName) {
                if ($classReflection->hasNativeMethod($methodName) && $classReflection->getNativeMethod($methodName)->getDeclaringClass()->getName() !== self::QUERY_BUILDER) {
                    return \true;
                }
            }
        }
        return \false;
    }
}
