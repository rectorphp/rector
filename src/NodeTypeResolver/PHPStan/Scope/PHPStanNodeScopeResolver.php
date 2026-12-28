<?php

declare (strict_types=1);
namespace Rector\NodeTypeResolver\PHPStan\Scope;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BitwiseNot;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\ErrorSuppress;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\UnaryPlus;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\PropertyHook;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\EnumCase;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PHPStan\Analyser\CalledMethodProcessor;
use PHPStan\Analyser\MutatingScope;
use PHPStan\Analyser\NodeCallbackScope;
use PHPStan\Analyser\NodeScopeResolver;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\UndefinedVariableException;
use PHPStan\Node\FunctionCallableNode;
use PHPStan\Node\InClassNode;
use PHPStan\Node\InstantiationCallableNode;
use PHPStan\Node\MethodCallableNode;
use PHPStan\Node\MethodReturnStatementsNode;
use PHPStan\Node\StaticMethodCallableNode;
use PHPStan\Node\UnreachableStatementNode;
use PHPStan\Node\VirtualNode;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\PhpDocParser\Parser\ParserException;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\ShouldNotHappenException;
use Rector\Contract\PhpParser\DecoratingNodeVisitorInterface;
use Rector\Contract\PhpParser\NodeTypeDecoratingNodeVisitorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\FileNode;
use Rector\PhpParser\NodeVisitor\NodeTypeDispatchingNodeVisitor;
use Rector\Util\Reflection\PrivatesAccessor;
/**
 * @inspired by https://github.com/silverstripe/silverstripe-upgrader/blob/532182b23e854d02e0b27e68ebc394f436de0682/src/UpgradeRule/PHP/Visitor/PHPStanScopeVisitor.php
 * - https://github.com/silverstripe/silverstripe-upgrader/pull/57/commits/e5c7cfa166ad940d9d4ff69537d9f7608e992359#diff-5e0807bb3dc03d6a8d8b6ad049abd774
 */
final class PHPStanNodeScopeResolver
{
    /**
     * @readonly
     */
    private NodeScopeResolver $nodeScopeResolver;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private \Rector\NodeTypeResolver\PHPStan\Scope\ScopeFactory $scopeFactory;
    /**
     * @readonly
     */
    private PrivatesAccessor $privatesAccessor;
    /**
     * @readonly
     */
    private CalledMethodProcessor $calledMethodProcessor;
    /**
     * @var string
     */
    private const CONTEXT = 'context';
    /**
     * @readonly
     */
    private NodeTraverser $nodeTraverser;
    /**
     * @param DecoratingNodeVisitorInterface[] $decoratingNodeVisitors
     */
    public function __construct(NodeScopeResolver $nodeScopeResolver, ReflectionProvider $reflectionProvider, array $decoratingNodeVisitors, \Rector\NodeTypeResolver\PHPStan\Scope\ScopeFactory $scopeFactory, PrivatesAccessor $privatesAccessor, CalledMethodProcessor $calledMethodProcessor)
    {
        $this->nodeScopeResolver = $nodeScopeResolver;
        $this->reflectionProvider = $reflectionProvider;
        $this->scopeFactory = $scopeFactory;
        $this->privatesAccessor = $privatesAccessor;
        $this->calledMethodProcessor = $calledMethodProcessor;
        $nodeTypeNodeVisitors = array_values(array_filter($decoratingNodeVisitors, static fn(DecoratingNodeVisitorInterface $decoratingNodeVisitor): bool => $decoratingNodeVisitor instanceof NodeTypeDecoratingNodeVisitorInterface));
        $everyNodeVisitors = array_filter($decoratingNodeVisitors, static fn(DecoratingNodeVisitorInterface $decoratingNodeVisitor): bool => !$decoratingNodeVisitor instanceof NodeTypeDecoratingNodeVisitorInterface);
        $this->nodeTraverser = new NodeTraverser(new NodeTypeDispatchingNodeVisitor($nodeTypeNodeVisitors), ...$everyNodeVisitors);
    }
    /**
     * @param Stmt[] $stmts
     * @return Stmt[]
     */
    public function processNodes(array $stmts, string $filePath, ?MutatingScope $formerMutatingScope = null): array
    {
        $scope = $formerMutatingScope ?? $this->scopeFactory->createFromFile($filePath);
        $this->fillScope($stmts, $scope);
        // use after scope filling so DecoratingNodeVisitorInterface instance can fetch the scope of target node
        // @see https://github.com/rectorphp/rector-src/pull/7721#discussion_r2595932460
        $this->nodeTraverser->traverse($stmts);
        return $stmts;
    }
    /**
     * @param Stmt[] $stmts
     */
    private function fillScope(array $stmts, MutatingScope $scope): void
    {
        $stmtsBelowSwitch = $this->resolveStmtsBelowSwitchWithoutDefault($stmts);
        $walkedStmtIds = [];
        /** @var array<string, ClassReflection> $walkedClassReflections */
        $walkedClassReflections = [];
        $nodeCallback = function (Node $node, MutatingScope $mutatingScope) use (&$nodeCallback, &$stmtsBelowSwitch, &$walkedStmtIds, &$walkedClassReflections): void {
            if ($node instanceof MethodReturnStatementsNode) {
                $classReflection = $node->getClassReflection();
                $walkedClassReflections[$classReflection->getName()] = $classReflection;
                return;
            }
            if ($mutatingScope instanceof NodeCallbackScope) {
                $mutatingScope = $mutatingScope->toWalkScope();
            }
            // the class reflection is resolved AFTER entering to class node,
            // PHPStan reports the scope it entered the class with here
            if ($node instanceof InClassNode) {
                $node->getOriginalNode()->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                return;
            }
            if ($node instanceof Trait_) {
                $this->processTrait($node, $mutatingScope, $nodeCallback);
                return;
            }
            // special case for unreachable nodes
            // early check here as UnreachableStatementNode is special VirtualNode
            // so node to be checked inside
            if ($node instanceof UnreachableStatementNode) {
                $this->processUnreachableStatementNode($node, $mutatingScope, $nodeCallback);
                return;
            }
            // init current Node set Attribute
            // not a VirtualNode, then set scope attribute
            // do not return early, as its properties will be checked next
            if (!$node instanceof VirtualNode) {
                $node->setAttribute(AttributeKey::SCOPE, $mutatingScope);
            }
            if ($node instanceof Return_ || $node instanceof Expression) {
                $walkedStmtIds[spl_object_id($node)] = \true;
            }
            foreach ($this->resolveStmtLists($node) as $stmtList) {
                foreach ($this->resolveStmtsBelowSwitchWithoutDefault($stmtList) as $stmtBelowSwitch) {
                    $stmtsBelowSwitch[] = $stmtBelowSwitch;
                }
            }
            // handle unwrapped stmts
            if ($node instanceof FileNode) {
                $this->nodeScopeResolverProcessNodes($node->stmts, $mutatingScope, $nodeCallback);
                return;
            }
            if (($node instanceof Expression || $node instanceof Return_ || $node instanceof EnumCase || $node instanceof Cast || $node instanceof YieldFrom || $node instanceof UnaryMinus || $node instanceof UnaryPlus || $node instanceof Throw_ || $node instanceof Empty_ || $node instanceof BooleanNot || $node instanceof Clone_ || $node instanceof ErrorSuppress || $node instanceof BitwiseNot || $node instanceof Eval_ || $node instanceof Print_ || $node instanceof Exit_ || $node instanceof Include_ || $node instanceof Instanceof_) && $node->expr instanceof Expr) {
                $node->expr->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                return;
            }
            if ($node instanceof ArrayDimFetch) {
                $node->var->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                if ($node->dim instanceof Expr) {
                    $node->dim->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                }
                return;
            }
            if ($node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef) {
                $this->processAssign($node, $mutatingScope);
                return;
            }
            if ($node instanceof Ternary) {
                $this->processTernary($node, $mutatingScope);
                return;
            }
            if ($node instanceof BinaryOp) {
                $this->processBinaryOp($node, $mutatingScope);
                return;
            }
            if ($node instanceof Foreach_) {
                // decorate key and value as well, with the nodes inside them, e.g. $this of $this->currentId
                foreach ([$node->keyVar, $node->valueVar] as $foreachVar) {
                    if ($foreachVar instanceof Expr) {
                        $this->decorateWithScope($foreachVar, $mutatingScope);
                    }
                }
                return;
            }
            if ($node instanceof For_) {
                foreach (array_merge($node->init, $node->cond, $node->loop) as $expr) {
                    $expr->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                    if ($expr instanceof BinaryOp) {
                        $this->processBinaryOp($expr, $mutatingScope);
                    }
                    if ($expr instanceof Assign) {
                        $this->processAssign($expr, $mutatingScope);
                    }
                }
                return;
            }
            if ($node instanceof Switch_) {
                $this->processSwitch($node, $mutatingScope);
                return;
            }
            if ($node instanceof TryCatch) {
                $this->processTryCatch($node, $mutatingScope);
                return;
            }
            if ($node instanceof NullableType) {
                $node->type->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                return;
            }
            if ($node instanceof StaticPropertyFetch || $node instanceof ClassConstFetch) {
                $node->class->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                $node->name->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                return;
            }
            if ($node instanceof PropertyFetch) {
                $node->var->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                $node->name->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                return;
            }
            if ($node instanceof ConstFetch) {
                $node->name->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                return;
            }
            if ($node instanceof CallLike) {
                $this->processCallLike($node, $mutatingScope);
                return;
            }
            if ($node instanceof Match_) {
                $this->processMatch($node, $mutatingScope);
                return;
            }
            if ($node instanceof Yield_) {
                $this->processYield($node, $mutatingScope);
                return;
            }
            if ($node instanceof Isset_ || $node instanceof Unset_) {
                $this->processIssetOrUnset($node, $mutatingScope);
                return;
            }
            if ($node instanceof Echo_) {
                $this->processEcho($node, $mutatingScope);
                return;
            }
            if ($node instanceof If_ || $node instanceof ElseIf_ || $node instanceof Do_ || $node instanceof While_) {
                $node->cond->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                return;
            }
            if ($node instanceof MethodCallableNode || $node instanceof FunctionCallableNode || $node instanceof StaticMethodCallableNode || $node instanceof InstantiationCallableNode) {
                $node->getOriginalNode()->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                $this->processCallLike($node->getOriginalNode(), $mutatingScope);
                return;
            }
        };
        $this->nodeScopeResolverProcessNodes($stmts, $scope, $nodeCallback);
        // PHPStan keeps the walk of a method, with its nodes and scopes, until the walk of its class is done.
        // The walk of a trait, or of a class method on scope refresh, never gets there
        foreach ($walkedClassReflections as $walkedClassReflection) {
            $this->calledMethodProcessor->clearCalledMethodResults($walkedClassReflection);
        }
        // PHPStan takes a throw or return below a switch that covers every value as its default case,
        // and skips it without reporting an UnreachableStatementNode
        // @see \PHPStan\Analyser\StatementsHandler::isImplicitDefaultCase()
        foreach ($stmtsBelowSwitch as [$firstCaseCond, $stmt]) {
            // an old scope says nothing here, as the stmt can hold new nodes on scope refresh
            if (isset($walkedStmtIds[spl_object_id($stmt)])) {
                continue;
            }
            // unlike the switch itself, the first case knows variables assigned in the switch condition
            $switchScope = $firstCaseCond->getAttribute(AttributeKey::SCOPE);
            if ($switchScope instanceof MutatingScope) {
                $this->fillScope([$stmt], $switchScope);
            }
        }
    }
    /**
     * PHPStan does not report case and finally nodes, so their stmts are resolved from the parent node
     *
     * @return array<Stmt[]>
     */
    private function resolveStmtLists(Node $node): array
    {
        if ($node instanceof Switch_) {
            return array_map(static fn(Case_ $case): array => $case->stmts, $node->cases);
        }
        if ($node instanceof TryCatch) {
            return [$node->stmts, $node->finally->stmts ?? []];
        }
        if ($node instanceof PropertyHook) {
            return is_array($node->body) ? [$node->body] : [];
        }
        return NodeGroup::isStmtAwareNode($node) ? [$node->stmts ?? []] : [];
    }
    /**
     * @param Stmt[] $stmts
     * @return list<array{Expr, Return_|Expression}>
     */
    private function resolveStmtsBelowSwitchWithoutDefault(array $stmts): array
    {
        $stmtsBelowSwitch = [];
        $firstCaseCond = null;
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Switch_) {
                $hasDefault = \false;
                foreach ($stmt->cases as $case) {
                    if (!$case->cond instanceof Expr) {
                        $hasDefault = \true;
                        break;
                    }
                }
                $firstCaseCond = $hasDefault ? null : $stmt->cases[0]->cond ?? null;
                continue;
            }
            if (!$stmt instanceof Return_ && !$stmt instanceof Expression) {
                continue;
            }
            if ($firstCaseCond instanceof Expr) {
                $stmtsBelowSwitch[] = [$firstCaseCond, $stmt];
            }
            $firstCaseCond = null;
        }
        return $stmtsBelowSwitch;
    }
    private function processYield(Yield_ $yield, MutatingScope $mutatingScope): void
    {
        if ($yield->key instanceof Expr) {
            $yield->key->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
        if ($yield->value instanceof Expr) {
            $yield->value->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
    }
    /**
     * @param \PhpParser\Node\Expr\Isset_|\PhpParser\Node\Stmt\Unset_ $node
     */
    private function processIssetOrUnset($node, MutatingScope $mutatingScope): void
    {
        foreach ($node->vars as $var) {
            $var->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
    }
    private function processEcho(Echo_ $echo, MutatingScope $mutatingScope): void
    {
        foreach ($echo->exprs as $expr) {
            $expr->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
    }
    private function processMatch(Match_ $match, MutatingScope $mutatingScope): void
    {
        $match->cond->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        foreach ($match->arms as $arm) {
            if ($arm->conds !== null) {
                foreach ($arm->conds as $cond) {
                    $cond->setAttribute(AttributeKey::SCOPE, $mutatingScope);
                }
            }
            $arm->body->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
    }
    /**
     * @param Stmt[] $stmts
     * @param callable(Node $node, MutatingScope $scope): void $nodeCallback
     */
    private function nodeScopeResolverProcessNodes(array $stmts, MutatingScope $mutatingScope, callable $nodeCallback): void
    {
        try {
            $this->nodeScopeResolver->processNodes($stmts, $mutatingScope, $nodeCallback);
        } catch (ParserErrorsException|ParserException|ShouldNotHappenException|UndefinedVariableException $exception) {
            // nothing we can do more precise here as error parsing from deep internal PHPStan
            // service with service injection we cannot reset in the middle of process
            // fallback to fill by found scope
            \Rector\NodeTypeResolver\PHPStan\Scope\RectorNodeScopeResolver::processNodes($stmts, $mutatingScope);
        }
    }
    private function processCallLike(CallLike $callLike, MutatingScope $mutatingScope): void
    {
        if ($callLike instanceof StaticCall) {
            $callLike->class->setAttribute(AttributeKey::SCOPE, $mutatingScope);
            $callLike->name->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        } elseif ($callLike instanceof MethodCall || $callLike instanceof NullsafeMethodCall) {
            $callLike->var->setAttribute(AttributeKey::SCOPE, $mutatingScope);
            $callLike->name->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        } elseif ($callLike instanceof FuncCall) {
            $callLike->name->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        } elseif ($callLike instanceof New_ && !$callLike->class instanceof Class_) {
            $callLike->class->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
        if ($callLike->isPartialFunctionApplication()) {
            return;
        }
        foreach ($callLike->getArgs() as $arg) {
            $arg->value->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
    }
    private function decorateWithScope(Expr $expr, MutatingScope $mutatingScope): void
    {
        // keep the scope PHPStan already attached, it is more precise than the foreach one
        foreach ((new NodeFinder())->findInstanceOf($expr, Node::class) as $node) {
            if (!$node->getAttribute(AttributeKey::SCOPE) instanceof MutatingScope) {
                $node->setAttribute(AttributeKey::SCOPE, $mutatingScope);
            }
        }
    }
    /**
     * @param \PhpParser\Node\Expr\Assign|\PhpParser\Node\Expr\AssignOp|\PhpParser\Node\Expr\AssignRef $assign
     */
    private function processAssign($assign, MutatingScope $mutatingScope): void
    {
        $assign->var->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        $assign->expr->setAttribute(AttributeKey::SCOPE, $mutatingScope);
    }
    private function processSwitch(Switch_ $switch, MutatingScope $mutatingScope): void
    {
        $switch->cond->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        // decorate value as well
        foreach ($switch->cases as $case) {
            $case->setAttribute(AttributeKey::SCOPE, $mutatingScope);
            $case->setAttribute(AttributeKey::SWITCH_SUBJECT, $switch->cond);
        }
    }
    private function processTryCatch(TryCatch $tryCatch, MutatingScope $mutatingScope): void
    {
        if ($tryCatch->finally instanceof Finally_) {
            $tryCatch->finally->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
    }
    /**
     * @param callable(Node $node, MutatingScope $scope): void $nodeCallback
     */
    private function processUnreachableStatementNode(UnreachableStatementNode $unreachableStatementNode, MutatingScope $mutatingScope, callable $nodeCallback): void
    {
        $originalStmt = $unreachableStatementNode->getOriginalStatement();
        $this->nodeScopeResolverProcessNodes(array_merge([$originalStmt], $unreachableStatementNode->getNextStatements()), $mutatingScope, $nodeCallback);
    }
    private function processBinaryOp(BinaryOp $binaryOp, MutatingScope $mutatingScope): void
    {
        if (!$binaryOp->left->getAttribute(AttributeKey::SCOPE) instanceof MutatingScope) {
            $binaryOp->left->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
        if (!$binaryOp->right->getAttribute(AttributeKey::SCOPE) instanceof MutatingScope) {
            $binaryOp->right->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
    }
    private function processTernary(Ternary $ternary, MutatingScope $mutatingScope): void
    {
        if ($ternary->if instanceof Expr && !$ternary->if->getAttribute(AttributeKey::SCOPE) instanceof MutatingScope) {
            $ternary->if->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
        if (!$ternary->else->getAttribute(AttributeKey::SCOPE) instanceof MutatingScope) {
            $ternary->else->setAttribute(AttributeKey::SCOPE, $mutatingScope);
        }
    }
    private function resolveClassName(Trait_ $trait): string
    {
        if ($trait->namespacedName instanceof Name) {
            return (string) $trait->namespacedName;
        }
        if (!$trait->name instanceof Identifier) {
            return '';
        }
        return $trait->name->toString();
    }
    /**
     * @param callable(Node $trait, MutatingScope $scope): void $nodeCallback
     */
    private function processTrait(Trait_ $trait, MutatingScope $mutatingScope, callable $nodeCallback): void
    {
        // PHPStan does not process trait-level attributes, fill their args here
        foreach ($trait->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attr) {
                foreach ($attr->args as $arg) {
                    $this->nodeScopeResolverProcessNodes([new Expression($arg->value)], $mutatingScope, $nodeCallback);
                }
            }
        }
        $traitName = $this->resolveClassName($trait);
        if (!$this->reflectionProvider->hasClass($traitName)) {
            $trait->setAttribute(AttributeKey::SCOPE, $mutatingScope);
            $this->nodeScopeResolverProcessNodes($trait->stmts, $mutatingScope, $nodeCallback);
            return;
        }
        $traitClassReflection = $this->reflectionProvider->getClass($traitName);
        $traitScope = clone $mutatingScope;
        /** @var ScopeContext $scopeContext */
        $scopeContext = $this->privatesAccessor->getPrivateProperty($traitScope, self::CONTEXT);
        $traitContext = clone $scopeContext;
        // before entering the class/trait again, we have to tell scope no class was set, otherwise it crashes
        $this->privatesAccessor->setPrivateProperty($traitContext, 'classReflection', $traitClassReflection);
        $this->privatesAccessor->setPrivateProperty($traitScope, self::CONTEXT, $traitContext);
        // the cloned scope keeps node callback scope cached from former context, reset it to use the trait context
        $this->privatesAccessor->setPrivateProperty($traitScope, 'nodeCallbackScope', null);
        $trait->setAttribute(AttributeKey::SCOPE, $traitScope);
        $this->nodeScopeResolverProcessNodes($trait->stmts, $traitScope, $nodeCallback);
    }
}
