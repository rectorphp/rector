<?php

declare (strict_types=1);
namespace Rector\TypeDeclaration\Rector\FunctionLike;

use PhpParser\Node\ClosureUse;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeVisitor;
use PHPStan\Type\ObjectType;
use Rector\NodeAnalyzer\CompactFuncCallAnalyzer;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPStanStaticTypeMapper\Enum\TypeKind;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\StaticTypeMapper\StaticTypeMapper;
/**
 * @see \Rector\Tests\TypeDeclaration\Rector\FunctionLike\AddClosureParamTypeFromVariableCallRector\AddClosureParamTypeFromVariableCallRectorTest
 */
final class AddClosureParamTypeFromVariableCallRector extends AbstractRector
{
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
    private CompactFuncCallAnalyzer $compactFuncCallAnalyzer;
    public function __construct(StaticTypeMapper $staticTypeMapper, BetterNodeFinder $betterNodeFinder, CompactFuncCallAnalyzer $compactFuncCallAnalyzer)
    {
        $this->staticTypeMapper = $staticTypeMapper;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->compactFuncCallAnalyzer = $compactFuncCallAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add closure param object type based on the argument the assigned closure variable is called with', [new CodeSample(<<<'CODE_SAMPLE'
$printItem = function ($item) {
    echo $item->name;
};

$printItem(new Item());
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$printItem = function (Item $item) {
    echo $item->name;
};

$printItem(new Item());
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ClassMethod::class, Function_::class, Closure::class];
    }
    /**
     * @param ClassMethod|Function_|Closure $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->stmts === null) {
            return null;
        }
        $closuresByVariableName = $this->collectAssignedClosures($node->stmts);
        if ($closuresByVariableName === []) {
            return null;
        }
        $hasChanged = \false;
        foreach ($closuresByVariableName as $variableName => $closure) {
            $argumentTypesByPosition = $this->collectCallArgumentTypes($node->stmts, $variableName, $closure);
            foreach ($closure->getParams() as $position => $param) {
                if (!isset($argumentTypesByPosition[$position])) {
                    continue;
                }
                if ($this->refactorClosureParam($param, $argumentTypesByPosition[$position])) {
                    $hasChanged = \true;
                }
            }
        }
        if ($hasChanged) {
            return $node;
        }
        return null;
    }
    /**
     * @param Node\Stmt[] $stmts
     * @return array<string, Closure>
     */
    private function collectAssignedClosures(array $stmts): array
    {
        $closuresByVariableName = [];
        $this->traverseNodesWithCallable($stmts, function (Node $node) use (&$closuresByVariableName): ?int {
            // do not descend into nested scopes
            if ($node instanceof Class_ || $node instanceof FunctionLike) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }
            if (!$node instanceof Assign) {
                return null;
            }
            if (!$node->var instanceof Variable) {
                return null;
            }
            if (!$node->expr instanceof Closure) {
                return null;
            }
            $variableName = $this->getName($node->var);
            if ($variableName === null) {
                return null;
            }
            $closuresByVariableName[$variableName] = $node->expr;
            return null;
        });
        return $closuresByVariableName;
    }
    /**
     * @param Node\Stmt[] $stmts
     * @return array<int, ObjectType>
     */
    private function collectCallArgumentTypes(array $stmts, string $variableName, Closure $closure): array
    {
        $objectTypesByPosition = [];
        $blockedPositions = [];
        $isPassedOn = \false;
        /** @var array<int, true> $knownVariableIds */
        $knownVariableIds = [];
        $this->traverseNodesWithCallable($stmts, function (Node $node) use ($variableName, $closure, &$objectTypesByPosition, &$blockedPositions, &$isPassedOn, &$knownVariableIds): ?int {
            // do not descend into nested scopes, e.g. recursive self-calls
            if ($node instanceof Class_ || $node === $closure) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }
            // e.g. fn ($item) => $closure($item)
            if ($node instanceof FunctionLike) {
                if ($this->isVariableInherited($node, $variableName)) {
                    $isPassedOn = \true;
                    return NodeVisitor::STOP_TRAVERSAL;
                }
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }
            if ($node instanceof Assign && $node->expr instanceof Closure) {
                $knownVariableIds[spl_object_id($node->var)] = \true;
                return null;
            }
            // e.g. $connection->pipeline($closure), where it is called with unknown args
            if ($node instanceof Variable) {
                if ($this->isName($node, $variableName) && !isset($knownVariableIds[spl_object_id($node)])) {
                    $isPassedOn = \true;
                    return NodeVisitor::STOP_TRAVERSAL;
                }
                return null;
            }
            if (!$node instanceof FuncCall || $node->isPartialFunctionApplication()) {
                return null;
            }
            // e.g. compact('closure'), where the closure gets out by its name
            if ($this->isPassedByName($node, $variableName)) {
                $isPassedOn = \true;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            if (!$node->name instanceof Variable || !$this->isName($node->name, $variableName)) {
                return null;
            }
            $knownVariableIds[spl_object_id($node->name)] = \true;
            foreach ($node->getArgs() as $position => $arg) {
                if ($arg->unpack) {
                    $blockedPositions[$position] = \true;
                    continue;
                }
                $argType = $this->getNativeType($arg->value);
                if (!$argType instanceof ObjectType) {
                    $blockedPositions[$position] = \true;
                    continue;
                }
                // conflicting object types across calls → skip this position
                if (isset($objectTypesByPosition[$position]) && $objectTypesByPosition[$position]->getClassName() !== $argType->getClassName()) {
                    $blockedPositions[$position] = \true;
                    continue;
                }
                $objectTypesByPosition[$position] = $argType;
            }
            return null;
        });
        if ($isPassedOn) {
            return [];
        }
        foreach (array_keys($blockedPositions) as $position) {
            unset($objectTypesByPosition[$position]);
        }
        return $objectTypesByPosition;
    }
    private function isPassedByName(FuncCall $funcCall, string $variableName): bool
    {
        if ($this->isName($funcCall, 'get_defined_vars')) {
            return \true;
        }
        return $this->compactFuncCallAnalyzer->isInCompact($funcCall, new Variable($variableName));
    }
    /**
     * Only a closure "use" or an arrow function reaches the variable of the outer scope
     */
    private function isVariableInherited(FunctionLike $functionLike, string $variableName): bool
    {
        if ($functionLike instanceof Closure) {
            $found = \false;
            foreach ($functionLike->uses as $closureUse) {
                if ($this->isName($closureUse->var, $variableName)) {
                    $found = \true;
                    break;
                }
            }
            return $found;
        }
        if (!$functionLike instanceof ArrowFunction) {
            return \false;
        }
        foreach ($functionLike->params as $param) {
            if ($this->isName($param->var, $variableName)) {
                return \false;
            }
        }
        return $this->betterNodeFinder->findVariableOfName($functionLike->expr, $variableName) instanceof Variable;
    }
    private function refactorClosureParam(Param $param, ObjectType $objectType): bool
    {
        if ($param->type instanceof Node) {
            return \false;
        }
        if ($param->variadic) {
            return \false;
        }
        $paramTypeNode = $this->staticTypeMapper->mapPHPStanTypeToPhpParserNode($objectType, TypeKind::PARAM);
        if (!$paramTypeNode instanceof Node) {
            return \false;
        }
        $param->type = $paramTypeNode;
        return \true;
    }
}
