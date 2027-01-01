<?php

declare (strict_types=1);
namespace Rector\PostRector\Rector;

use RectorPrefix202701\Nette\Utils\Strings;
use PhpParser\Comment;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitor;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\Configuration\RenamedClassesDataCollector;
use Rector\PhpParser\Node\FileNode;
use Rector\PostRector\Guard\AddUseStatementGuard;
use Rector\Renaming\Collector\RenamedNameCollector;
final class ClassRenamingPostRector extends \Rector\PostRector\Rector\AbstractPostRector
{
    /**
     * @readonly
     */
    private RenamedClassesDataCollector $renamedClassesDataCollector;
    /**
     * @readonly
     */
    private RenamedNameCollector $renamedNameCollector;
    /**
     * @readonly
     */
    private AddUseStatementGuard $addUseStatementGuard;
    /**
     * @var array<string, string>
     */
    private array $oldToNewClasses = [];
    public function __construct(RenamedClassesDataCollector $renamedClassesDataCollector, RenamedNameCollector $renamedNameCollector, AddUseStatementGuard $addUseStatementGuard)
    {
        $this->renamedClassesDataCollector = $renamedClassesDataCollector;
        $this->renamedNameCollector = $renamedNameCollector;
        $this->addUseStatementGuard = $addUseStatementGuard;
    }
    /**
     * @return int|FileNode
     */
    public function enterNode(Node $node)
    {
        // the FileNode resolves the namespace-or-file placement internally
        if ($node instanceof FileNode) {
            // keep only the uses that were actually renamed
            $removedUses = array_filter($this->renamedClassesDataCollector->getOldClasses(), \Closure::fromCallable([$this->renamedNameCollector, 'has']));
            // names that were not renamed are not imported again without auto import
            if (!SimpleParameterProvider::provideBoolParameter(Option::AUTO_IMPORT_NAMES)) {
                $removedUses = array_filter($removedUses, fn(string $removedUse): bool => !$this->isStillUsed($node, $removedUse));
            }
            if ($node->removeImports($removedUses)) {
                $this->addRectorClassWithLine($node);
            }
            $this->renamedNameCollector->reset();
            return $node;
        }
        // nothing else to handle here, as the first node we'll hit is handled above
        return NodeVisitor::STOP_TRAVERSAL;
    }
    public function shouldTraverse(array $stmts): bool
    {
        $this->oldToNewClasses = $this->renamedClassesDataCollector->getOldToNewClasses();
        if ($this->oldToNewClasses === []) {
            return \false;
        }
        return $this->addUseStatementGuard->shouldTraverse($stmts, $this->getFile());
    }
    private function isStillUsed(FileNode $fileNode, string $className): bool
    {
        $newClassName = $this->renamedClassesDataCollector->matchNewClass($className);
        $shortNames = [];
        foreach ($fileNode->getUses() as $use) {
            foreach ($use->uses as $useUse) {
                if (strcasecmp($useUse->name->toString(), $className) === 0) {
                    $shortNames[] = preg_quote($useUse->getAlias()->toString(), '#');
                }
            }
        }
        if ($shortNames === []) {
            return \false;
        }
        // the short name in a docblock tag, e.g. "@see SomeClass::run()"
        $docblockRegex = '#@[^\n]*(?<![\w\\\\$])(' . implode('|', $shortNames) . ')(?!\w)#i';
        $nodeFinder = new NodeFinder();
        $usedNode = $nodeFinder->findFirst($fileNode->stmts, static function (Node $node) use ($className, $newClassName, $docblockRegex): bool {
            // the new name can differ in case only
            if ($node instanceof FullyQualified && $node->toString() !== $newClassName && strcasecmp($node->toString(), $className) === 0) {
                return \true;
            }
            $found = \false;
            foreach ($node->getComments() as $comment) {
                if ($comment instanceof Doc && Strings::match($comment->getText(), $docblockRegex) !== null) {
                    $found = \true;
                    break;
                }
            }
            return $found;
        });
        return $usedNode instanceof Node;
    }
}
