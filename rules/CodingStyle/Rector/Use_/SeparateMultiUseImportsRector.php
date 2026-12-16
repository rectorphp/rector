<?php

declare (strict_types=1);
namespace Rector\CodingStyle\Rector\Use_;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\Node\Stmt\Use_;
use Rector\PhpParser\Node\FileNode;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodingStyle\Rector\Use_\SeparateMultiUseImportsRector\SeparateMultiUseImportsRectorTest
 */
final class SeparateMultiUseImportsRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Split multi use imports and trait statements to standalone lines', [new CodeSample(<<<'CODE_SAMPLE'
use A, B;

class SomeClass
{
    use SomeTrait, AnotherTrait;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use A;
use B;

class SomeClass
{
    use SomeTrait;
    use AnotherTrait;
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [FileNode::class, Namespace_::class, Class_::class];
    }
    /**
     * @param FileNode|Namespace_|Class_ $node
     * @return \PhpParser\Node\Stmt\Class_|\PhpParser\Node\Stmt\Namespace_|\Rector\PhpParser\Node\FileNode|null
     */
    public function refactor(Node $node)
    {
        if ($node instanceof FileNode && $node->isNamespaced()) {
            // handled in Namespace_
            return null;
        }
        // build a new list rather than splicing into the one being iterated, whose keys
        // would no longer match after the first split
        $hasChanged = \false;
        $stmts = [];
        foreach ($node->stmts as $stmt) {
            $separatedStmts = null;
            if ($stmt instanceof Use_) {
                $separatedStmts = $this->refactorUseImport($stmt);
            } elseif ($stmt instanceof TraitUse) {
                $separatedStmts = $this->refactorTraitUse($stmt);
            }
            if ($separatedStmts === null) {
                $stmts[] = $stmt;
                continue;
            }
            $stmts = array_merge($stmts, $separatedStmts);
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        $node->stmts = $stmts;
        return $node;
    }
    /**
     * @return Use_[]|null $use
     */
    private function refactorUseImport(Use_ $use): ?array
    {
        if (count($use->uses) < 2) {
            return null;
        }
        $uses = [];
        foreach ($use->uses as $singleUse) {
            $uses[] = new Use_([$singleUse], $use->type);
        }
        return $uses;
    }
    /**
     * @return TraitUse[]|null
     */
    private function refactorTraitUse(TraitUse $traitUse): ?array
    {
        if (count($traitUse->traits) < 2) {
            return null;
        }
        $traitNames = array_map(static fn(Name $name): string => $name->toString(), $traitUse->traits);
        foreach ($traitUse->adaptations as $traitAdaptation) {
            // an adaptation that names no trait applies to all of them, and one that
            // names a trait used elsewhere belongs to no statement here; either way it
            // cannot follow a single trait, so the statement is left alone
            if (!$traitAdaptation->trait instanceof Name) {
                return null;
            }
            if (!in_array($traitAdaptation->trait->toString(), $traitNames, \true)) {
                return null;
            }
        }
        $traitUses = [];
        foreach ($traitUse->traits as $singleTraitUse) {
            $adaptation = [];
            foreach ($traitUse->adaptations as $traitAdaptation) {
                if ($traitAdaptation->trait instanceof Name && $traitAdaptation->trait->toString() === $singleTraitUse->toString()) {
                    $adaptation[] = $traitAdaptation;
                }
            }
            $traitUses[] = new TraitUse([$singleTraitUse], $adaptation);
        }
        return $traitUses;
    }
}
