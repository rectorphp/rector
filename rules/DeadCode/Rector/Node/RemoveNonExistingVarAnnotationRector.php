<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Node;

use RectorPrefix202701\Nette\Utils\Strings;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\InlineHTML;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\While_;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NameNode;
use PHPStan\PhpDocParser\Ast\Type\ThisTypeNode;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\NodeManipulator\StmtsManipulator;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\FileNode;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\Node\RemoveNonExistingVarAnnotationRector\RemoveNonExistingVarAnnotationRectorTest
 */
final class RemoveNonExistingVarAnnotationRector extends AbstractRector
{
    /**
     * @readonly
     */
    private StmtsManipulator $stmtsManipulator;
    /**
     * @readonly
     */
    private DocBlockUpdater $docBlockUpdater;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var array<class-string<Stmt>>
     */
    private const NODE_TYPES = [Foreach_::class, Static_::class, Echo_::class, Return_::class, Expression::class, If_::class, While_::class, Switch_::class, Nop::class];
    public function __construct(StmtsManipulator $stmtsManipulator, DocBlockUpdater $docBlockUpdater, PhpDocInfoFactory $phpDocInfoFactory, ValueResolver $valueResolver, BetterNodeFinder $betterNodeFinder)
    {
        $this->stmtsManipulator = $stmtsManipulator;
        $this->docBlockUpdater = $docBlockUpdater;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->valueResolver = $valueResolver;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Removes non-existing @var annotations above the code, or renames them to the assigned variable their type matches', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function get()
    {
        /** @var Training[] $trainings */
        return $this->getData();
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function get()
    {
        return $this->getData();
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
        return NodeGroup::STMTS_AWARE_SCOPES;
    }
    /**
     * @param ClassMethod|Function_|Closure|FileNode $node
     */
    public function refactor(Node $node): ?Node
    {
        $isFileScope = $node instanceof FileNode;
        $hasChanged = $this->stmtsManipulator->traverseStmtsAwareInScope($node, fn(Node $stmtsAware, array $parentNodes): bool => $this->refactorStmtsAware($stmtsAware, $parentNodes, $isFileScope));
        return $hasChanged ? $node : null;
    }
    /**
     * @param StmtsAware $node
     * @param Node[] $parentNodes
     */
    private function refactorStmtsAware(Node $node, array $parentNodes, bool $isFileScope): bool
    {
        if ($node->stmts === null) {
            return \false;
        }
        $hasChanged = \false;
        $extractValues = [];
        foreach ($node->stmts as $key => $stmt) {
            $hasChangedStmt = \false;
            if ($stmt instanceof Expression && $stmt->expr instanceof FuncCall && $this->isName($stmt->expr, 'extract') && !$stmt->expr->isFirstClassCallable()) {
                $extractArg = $stmt->expr->getArg('array', 0);
                if (!$extractArg instanceof Arg) {
                    break;
                }
                $appendExtractValues = $this->valueResolver->getValue($extractArg->value);
                if (!is_array($appendExtractValues)) {
                    // nothing can do as value is dynamic
                    break;
                }
                $extractValues = array_merge($extractValues, array_keys($appendExtractValues));
                continue;
            }
            if ($stmt instanceof Static_) {
                foreach ($stmt->vars as $staticVar) {
                    $staticVarName = $this->getName($staticVar->var);
                    if ($staticVarName === null) {
                        continue;
                    }
                    $extractValues[] = $staticVarName;
                }
            }
            if ($this->shouldSkip($node, $key, $stmt, $extractValues, $parentNodes)) {
                continue;
            }
            $phpDocInfo = $this->phpDocInfoFactory->createFromNodeOrEmpty($stmt);
            $varTagValueNodes = $phpDocInfo->getPhpDocNode()->getVarTagValues();
            foreach ($varTagValueNodes as $varTagValueNode) {
                $variableName = ltrim($varTagValueNode->variableName, '$');
                // the object rendering a view or template, known only to the IDE
                if ($isFileScope && $this->isThisVarTag($varTagValueNode)) {
                    continue;
                }
                if ($variableName === '' && $this->isAllowedEmptyVariableName($stmt, $varTagValueNode)) {
                    continue;
                }
                if ($this->hasVariableName($stmt, $variableName)) {
                    continue;
                }
                $comments = $node->getComments();
                if (isset($comments[1])) {
                    // skip edge case with double comment, as impossible to resolve by PHPStan doc parser
                    continue;
                }
                if ($this->stmtsManipulator->isVariableUsedInNextStmt($node, $key + 1, $variableName, $parentNodes)) {
                    continue;
                }
                $assignedVariableName = $this->matchAssignedVariableName($stmt, $varTagValueNode);
                if ($variableName !== '' && $assignedVariableName !== null && count($varTagValueNodes) === 1) {
                    $varTagValueNode->variableName = '$' . $assignedVariableName;
                    $hasChangedStmt = \true;
                    continue;
                }
                if ($variableName === '') {
                    $phpDocInfo->removeByType(VarTagValueNode::class);
                } else {
                    $phpDocInfo->removeByType(VarTagValueNode::class, $variableName);
                }
                $hasChangedStmt = \true;
            }
            if ($hasChangedStmt) {
                $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($stmt);
                $hasChanged = \true;
            }
        }
        return $hasChanged;
    }
    /**
     * @param StmtsAware $stmtsAware
     * @param string[] $extractValues
     * @param Node[] $parentNodes
     */
    private function shouldSkip(Node $stmtsAware, int $key, Stmt $stmt, array $extractValues, array $parentNodes): bool
    {
        if (!in_array(get_class($stmt), self::NODE_TYPES, \true)) {
            return \true;
        }
        if (count($stmt->getComments()) !== 1) {
            return \true;
        }
        foreach ($extractValues as $extractValue) {
            if ($this->stmtsManipulator->isVariableUsedInNextStmt($stmtsAware, $key + 1, $extractValue, $parentNodes)) {
                return \true;
            }
        }
        return isset($stmtsAware->stmts[$key + 1]) && $stmtsAware->stmts[$key + 1] instanceof InlineHTML;
    }
    private function isThisVarTag(VarTagValueNode $varTagValueNode): bool
    {
        if ($varTagValueNode->variableName === '$this') {
            return \true;
        }
        // type and name in reversed order are parsed as a "$this" type with a description
        return $varTagValueNode->variableName === '' && $varTagValueNode->type instanceof ThisTypeNode && $varTagValueNode->description !== '';
    }
    private function hasVariableName(Stmt $stmt, string $variableName): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($stmt, function (Node $node) use ($variableName): bool {
            if (!$node instanceof Variable) {
                return \false;
            }
            return $this->isName($node, $variableName);
        });
    }
    /**
     * Matches the variable assigned from a call, when it is named after the @var type,
     * e.g. "ProductInterface" fits "$product" and "$firstProduct"
     */
    private function matchAssignedVariableName(Stmt $stmt, VarTagValueNode $varTagValueNode): ?string
    {
        if (!$stmt instanceof Expression || !$stmt->expr instanceof Assign) {
            return null;
        }
        $assign = $stmt->expr;
        if (!$assign->var instanceof Variable || !$assign->expr instanceof CallLike || $assign->expr instanceof New_) {
            return null;
        }
        $variableName = $this->getName($assign->var);
        if ($variableName === null) {
            return null;
        }
        $typeNames = array_filter(explode('|', trim((string) $varTagValueNode->type, '?()')), static fn(string $typeName): bool => strtolower(trim($typeName)) !== 'null');
        if (count($typeNames) !== 1) {
            return null;
        }
        $shortName = Strings::after('\\' . trim(current($typeNames)), '\\', -1);
        $shortName = (string) preg_replace('#Interface$#', '', (string) $shortName);
        if ($shortName === '') {
            return null;
        }
        if (strcasecmp($variableName, $shortName) === 0) {
            return $variableName;
        }
        return ctype_upper($shortName[0]) && substr_compare($variableName, $shortName, -strlen($shortName)) === 0 ? $variableName : null;
    }
    private function isAllowedEmptyVariableName(Stmt $stmt, VarTagValueNode $varTagValueNode): bool
    {
        if ($stmt instanceof Return_ && $stmt->expr instanceof CallLike && !$stmt->expr instanceof New_) {
            return \true;
        }
        // generic/template narrowing over the instantiated class, e.g. /** @var self<TValue, never> */ return new self(...)
        if ($stmt instanceof Return_ && $stmt->expr instanceof New_ && $this->isGenericTypeOfNewClass($stmt->expr, $varTagValueNode)) {
            return \true;
        }
        return $stmt instanceof Expression && $stmt->expr instanceof Assign && $stmt->expr->var instanceof Variable;
    }
    private function isGenericTypeOfNewClass(New_ $new, VarTagValueNode $varTagValueNode): bool
    {
        if (!$varTagValueNode->type instanceof GenericTypeNode) {
            return \false;
        }
        $newClassName = $this->getName($new->class);
        if ($newClassName === null) {
            return \false;
        }
        $genericName = $varTagValueNode->type->type;
        $genericClassName = $genericName instanceof NameNode ? $genericName->toString() : $genericName->name;
        return strcasecmp($genericClassName, $newClassName) === 0;
    }
}
