<?php

declare (strict_types=1);
namespace Rector\TypeDeclaration\Rector\Closure;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeVisitor;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\NeverType;
use Rector\NodeAnalyzer\MixinClosureAnalyzer;
use Rector\NodeAnalyzer\VariableAnalyzer;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPStanStaticTypeMapper\Enum\TypeKind;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\StaticTypeMapper\StaticTypeMapper;
use Rector\TypeDeclaration\TypeAnalyzer\TooWideReturnTypeAnalyzer;
use Rector\TypeDeclaration\TypeInferer\ReturnTypeInferer;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector\ClosureReturnTypeRectorTest
 */
final class ClosureReturnTypeRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private ReturnTypeInferer $returnTypeInferer;
    /**
     * @readonly
     */
    private StaticTypeMapper $staticTypeMapper;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private TooWideReturnTypeAnalyzer $tooWideReturnTypeAnalyzer;
    /**
     * @readonly
     */
    private VariableAnalyzer $variableAnalyzer;
    /**
     * @readonly
     */
    private MixinClosureAnalyzer $mixinClosureAnalyzer;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    public function __construct(ReturnTypeInferer $returnTypeInferer, StaticTypeMapper $staticTypeMapper, BetterNodeFinder $betterNodeFinder, TooWideReturnTypeAnalyzer $tooWideReturnTypeAnalyzer, VariableAnalyzer $variableAnalyzer, MixinClosureAnalyzer $mixinClosureAnalyzer, ReflectionResolver $reflectionResolver)
    {
        $this->returnTypeInferer = $returnTypeInferer;
        $this->staticTypeMapper = $staticTypeMapper;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->tooWideReturnTypeAnalyzer = $tooWideReturnTypeAnalyzer;
        $this->variableAnalyzer = $variableAnalyzer;
        $this->mixinClosureAnalyzer = $mixinClosureAnalyzer;
        $this->reflectionResolver = $reflectionResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add return type to closures based on known return values', [new CodeSample(<<<'CODE_SAMPLE'
function () {
    return 100;
};
CODE_SAMPLE
, <<<'CODE_SAMPLE'
function (): int {
    return 100;
};
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Closure::class];
    }
    /**
     * @param Closure $node
     */
    public function refactor(Node $node): ?Node
    {
        // type is already set
        if ($node->returnType instanceof Node) {
            return null;
        }
        $closureReturnType = $this->returnTypeInferer->inferFunctionLike($node);
        // handled by other rules
        if ($closureReturnType instanceof NeverType) {
            return null;
        }
        $returnedExprs = [];
        foreach ($this->betterNodeFinder->findReturnsScoped($node) as $return) {
            if ($return->expr instanceof Expr) {
                $returnedExprs[] = $return->expr;
            }
        }
        // value can be changed from outside, e.g. after a closure is created
        // isset() and empty() always return bool, whatever the by-ref value is
        $hasByRefVariable = \false;
        $this->traverseNodesWithCallable($returnedExprs, function (Node $node) use (&$hasByRefVariable): ?int {
            if ($node instanceof Isset_ || $node instanceof Empty_) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }
            if ($node instanceof Variable && $this->variableAnalyzer->isBoundByReference($node)) {
                $hasByRefVariable = \true;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            return null;
        });
        if ($hasByRefVariable) {
            return null;
        }
        // a closure of a mixin is bound to another object, where $this->method() is a macro of that object
        if ($this->isMixinClosureCallingMacro($node, $returnedExprs)) {
            return null;
        }
        if ($this->tooWideReturnTypeAnalyzer->isTooWide($closureReturnType, $returnedExprs)) {
            return null;
        }
        $returnTypeNode = $this->staticTypeMapper->mapPHPStanTypeToPhpParserNode($closureReturnType, TypeKind::RETURN);
        if (!$returnTypeNode instanceof Node) {
            return null;
        }
        $node->returnType = $returnTypeNode;
        return $node;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_70;
    }
    /**
     * @param Expr[] $returnedExprs
     */
    private function isMixinClosureCallingMacro(Closure $closure, array $returnedExprs): bool
    {
        // cheap node check first, before any reflection or AST resolve
        $thisMethodCalls = array_filter($returnedExprs, fn(Expr $expr): bool => $expr instanceof MethodCall && $this->isName($expr->var, 'this'));
        if ($thisMethodCalls === []) {
            return \false;
        }
        $scope = $closure->getAttribute(AttributeKey::SCOPE);
        if (!$scope instanceof Scope) {
            return \false;
        }
        $methodReflection = $scope->getFunction();
        if (!$methodReflection instanceof MethodReflection) {
            return \false;
        }
        if (!$this->mixinClosureAnalyzer->returnsOnlyClosures($methodReflection)) {
            return \false;
        }
        // another method of the mixin, which is a macro at runtime
        return array_any($thisMethodCalls, function (MethodCall $methodCall): bool {
            $calledMethodReflection = $this->reflectionResolver->resolveMethodReflectionFromMethodCall($methodCall);
            return $calledMethodReflection instanceof MethodReflection && $this->mixinClosureAnalyzer->returnsOnlyClosures($calledMethodReflection);
        });
    }
}
