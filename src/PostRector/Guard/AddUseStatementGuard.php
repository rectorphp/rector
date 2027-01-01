<?php

declare (strict_types=1);
namespace Rector\PostRector\Guard;

use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\PhpParser\Node\FileNode;
use Rector\ValueObject\Application\File;
final class AddUseStatementGuard
{
    /**
     * @var array<string, bool>
     */
    private array $shouldTraverseOnFiles = [];
    /**
     * @param Stmt[] $stmts
     */
    public function shouldTraverse(array $stmts, File $file): bool
    {
        if (!SimpleParameterProvider::provideBoolParameter(Option::AUTO_IMPORT_NAMES) && !$this->isChangedFileWithClassImport($file)) {
            return \false;
        }
        $filePath = $file->getFilePath();
        if (isset($this->shouldTraverseOnFiles[$filePath])) {
            return $this->shouldTraverseOnFiles[$filePath];
        }
        $totalNamespaces = 0;
        // just loop the first level stmts to locate namespace to improve performance
        // as namespace is always on first level
        if (isset($stmts[0]) && $stmts[0] instanceof FileNode) {
            $stmts = $stmts[0]->stmts;
        }
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Namespace_) {
                ++$totalNamespaces;
            }
            // skip if 2 namespaces are present
            if ($totalNamespaces === 2) {
                return $this->shouldTraverseOnFiles[$filePath] = \false;
            }
        }
        return $this->shouldTraverseOnFiles[$filePath] = !$file->containsHTML();
    }
    /**
     * Without auto import, names added by rules follow the original file: imported only if it imports classes already
     */
    private function isChangedFileWithClassImport(File $file): bool
    {
        if ($file->getRectorWithLineChanges() === []) {
            return \false;
        }
        $fileNode = $file->getOldStmts()[0] ?? null;
        if (!$fileNode instanceof FileNode) {
            return \false;
        }
        $found = \false;
        foreach ($fileNode->getUsesAndGroupUses() as $use) {
            if (!in_array($use->type, [Use_::TYPE_FUNCTION, Use_::TYPE_CONSTANT], \true)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
