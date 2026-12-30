<?php

declare (strict_types=1);
namespace Rector\PHPUnit\NodeFactory;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\Enum\ConsecutiveVariable;
final class UsedVariablesResolver
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    public function __construct(BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    /**
     * @return Variable[]
     */
    public function resolveUsedVariables(MethodCall $withConsecutiveMethodCall, ?Stmt $returnStmt, ?MethodCall $willReturnOnConsecutiveMethodCall = null): array
    {
        $consecutiveArgs = $withConsecutiveMethodCall->getArgs();
        if ($willReturnOnConsecutiveMethodCall instanceof MethodCall) {
            $consecutiveArgs = array_merge($consecutiveArgs, $willReturnOnConsecutiveMethodCall->getArgs());
        }
        $stmtVariables = $returnStmt instanceof Stmt ? $this->resolveUniqueVariables([$returnStmt]) : [];
        return $this->resolveUniqueVariables(array_merge($consecutiveArgs, $stmtVariables));
    }
    /**
     * @param Node[] $nodes
     * @return Variable[]
     */
    private function resolveUniqueVariables(array $nodes): array
    {
        /** @var Variable[] $usedVariables */
        $usedVariables = $this->betterNodeFinder->findInstancesOfScoped($nodes, Variable::class);
        $arrowFunctionParamVariableIds = $this->resolveArrowFunctionParamVariableIds($nodes);
        $uniqueUsedVariables = [];
        foreach ($usedVariables as $usedVariable) {
            // arrow function own parameter, not defined outside
            if (isset($arrowFunctionParamVariableIds[spl_object_id($usedVariable)])) {
                continue;
            }
            if ($this->nodeNameResolver->isNames($usedVariable, ['this', ConsecutiveVariable::MATCHER, ConsecutiveVariable::PARAMETERS])) {
                continue;
            }
            $usedVariableName = $this->nodeNameResolver->getName($usedVariable);
            if ($usedVariableName === null) {
                continue;
            }
            $uniqueUsedVariables[$usedVariableName] = $usedVariable;
        }
        return $uniqueUsedVariables;
    }
    /**
     * @param Node[] $nodes
     * @return array<int, true>
     */
    private function resolveArrowFunctionParamVariableIds(array $nodes): array
    {
        $paramVariableIds = [];
        /** @var ArrowFunction[] $arrowFunctions */
        $arrowFunctions = $this->betterNodeFinder->findInstancesOf($nodes, [ArrowFunction::class]);
        foreach ($arrowFunctions as $arrowFunction) {
            $paramNames = [];
            foreach ($arrowFunction->params as $param) {
                $paramNames[] = $this->nodeNameResolver->getName($param->var);
            }
            /** @var Variable[] $variables */
            $variables = $this->betterNodeFinder->findInstancesOf($arrowFunction, [Variable::class]);
            foreach ($variables as $variable) {
                if (in_array($this->nodeNameResolver->getName($variable), $paramNames, \true)) {
                    $paramVariableIds[spl_object_id($variable)] = \true;
                }
            }
        }
        return $paramVariableIds;
    }
}
