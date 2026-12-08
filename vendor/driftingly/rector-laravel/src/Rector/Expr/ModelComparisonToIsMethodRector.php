<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Expr;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\PhpParser\AstResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Expr\ModelComparisonToIsMethodRector\ModelComparisonToIsMethodRectorTest;
/**
 * @see ModelComparisonToIsMethodRectorTest
 */
final class ModelComparisonToIsMethodRector extends AbstractRector
{
    /**
     * @readonly
     */
    private AstResolver $astResolver;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(AstResolver $astResolver, ReflectionProvider $reflectionProvider)
    {
        $this->astResolver = $astResolver;
        $this->reflectionProvider = $reflectionProvider;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Convert model ID comparisons to use the is() method', [new CodeSample(<<<'CODE_SAMPLE'
$team->user_id === $user->id;
$post->author_id === $author->id;
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$team->user()->is($user);
$post->author()->is($author);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Equal::class, Identical::class];
    }
    /**
     * @param  Equal|Identical  $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if (!$node->left instanceof PropertyFetch || !$node->right instanceof PropertyFetch) {
            return null;
        }
        return $this->refactorForeignKeyComparison($node->left, $node->right) ?? $this->refactorForeignKeyComparison($node->right, $node->left);
    }
    private function refactorForeignKeyComparison(PropertyFetch $foreignKeyFetch, PropertyFetch $ownerKeyFetch): ?MethodCall
    {
        $foreignKey = $this->getName($foreignKeyFetch->name);
        $ownerKey = $this->getName($ownerKeyFetch->name);
        if ($foreignKey === null || $ownerKey === null) {
            return null;
        }
        // "national_team_id" => "nationalTeam", keys are verified against the relation below
        $lastUnderscorePosition = strrpos($foreignKey, '_');
        if ($lastUnderscorePosition === \false || $lastUnderscorePosition === 0) {
            return null;
        }
        $relationName = lcfirst(str_replace('_', '', ucwords((string) substr($foreignKey, 0, $lastUnderscorePosition), '_')));
        $childClassName = $this->resolveModelClassName($foreignKeyFetch->var);
        $relatedClassName = $this->resolveModelClassName($ownerKeyFetch->var);
        if ($childClassName === null || $relatedClassName === null) {
            return null;
        }
        if (!$this->isBelongsToRelation($childClassName, $relationName, $relatedClassName, $foreignKey, $ownerKey)) {
            return null;
        }
        $relationCall = new MethodCall($foreignKeyFetch->var, new Identifier($relationName));
        return new MethodCall($relationCall, new Identifier('is'), [new Arg($ownerKeyFetch->var)]);
    }
    private function resolveModelClassName(Expr $expr): ?string
    {
        if (!$this->isObjectType($expr, new ObjectType('Illuminate\Database\Eloquent\Model'))) {
            return null;
        }
        $classNames = $this->getType($expr)->getObjectClassNames();
        return count($classNames) === 1 ? $classNames[0] : null;
    }
    /**
     * Checks the relation method is "return $this->belongsTo(Related::class, ...)" with matching keys
     */
    private function isBelongsToRelation(string $childClassName, string $relationName, string $relatedClassName, string $foreignKey, string $ownerKey): bool
    {
        if (!$this->reflectionProvider->hasClass($childClassName)) {
            return \false;
        }
        $childClassReflection = $this->reflectionProvider->getClass($childClassName);
        if (!$childClassReflection->hasNativeMethod($relationName)) {
            return \false;
        }
        $classMethod = $this->astResolver->resolveClassMethodFromMethodReflection($childClassReflection->getNativeMethod($relationName));
        if (!$classMethod instanceof ClassMethod || $classMethod->stmts === null || count($classMethod->stmts) !== 1) {
            return \false;
        }
        $return = $classMethod->stmts[0];
        if (!$return instanceof Return_ || !$return->expr instanceof MethodCall) {
            return \false;
        }
        $belongsToCall = $return->expr;
        if (!$this->isName($belongsToCall->var, 'this') || !$this->isName($belongsToCall->name, 'belongsTo')) {
            return \false;
        }
        $args = $belongsToCall->getArgs();
        if ($args === [] || !$args[0]->value instanceof ClassConstFetch || !$this->isName($args[0]->value->name, 'class')) {
            return \false;
        }
        $relationClassName = $this->getName($args[0]->value->class);
        if ($relationClassName === null) {
            return \false;
        }
        // custom keys must be string literals to be compared
        foreach (array_slice($args, 1) as $arg) {
            if (!$arg->value instanceof String_) {
                return \false;
            }
        }
        // is() compares tables too, so the compared model must be exactly the related model
        if ($relationClassName !== $relatedClassName) {
            return \false;
        }
        $relatedKeyName = $this->resolvePrimaryKeyName($relationClassName);
        if ($relatedKeyName === null) {
            return \false;
        }
        $expectedOwnerKey = $this->resolveStringArg($args, 2) ?? $relatedKeyName;
        $expectedForeignKey = $this->resolveStringArg($args, 1) ?? $this->snake($relationName) . '_' . $relatedKeyName;
        return $expectedOwnerKey === $ownerKey && $expectedForeignKey === $foreignKey;
    }
    /**
     * @param  Arg[]  $args
     */
    private function resolveStringArg(array $args, int $position): ?string
    {
        if (!isset($args[$position])) {
            return null;
        }
        $value = $args[$position]->value;
        return $value instanceof String_ ? $value->value : null;
    }
    private function resolvePrimaryKeyName(string $className): ?string
    {
        if (!$this->reflectionProvider->hasClass($className)) {
            return null;
        }
        $nativeReflection = $this->reflectionProvider->getClass($className)->getNativeReflection();
        // custom getKeyName() cannot be resolved statically
        if ($nativeReflection->getMethod('getKeyName')->getDeclaringClass()->getName() !== 'Illuminate\Database\Eloquent\Model') {
            return null;
        }
        $primaryKey = $nativeReflection->getDefaultProperties()['primaryKey'] ?? null;
        return is_string($primaryKey) ? $primaryKey : null;
    }
    private function snake(string $value): string
    {
        return strtolower((string) preg_replace('/(.)(?=[A-Z])/u', '$1_', $value));
    }
}
