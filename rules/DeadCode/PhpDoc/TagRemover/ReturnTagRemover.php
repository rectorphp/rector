<?php

declare (strict_types=1);
namespace Rector\DeadCode\PhpDoc\TagRemover;

use RectorPrefix202612\Nette\Utils\Strings;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTextNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfo;
use Rector\DeadCode\PhpDoc\DeadReturnTagValueNodeAnalyzer;
final class ReturnTagRemover
{
    /**
     * @readonly
     */
    private DeadReturnTagValueNodeAnalyzer $deadReturnTagValueNodeAnalyzer;
    /**
     * @var string
     */
    private const TEXT_BELOW_EMPTY_LINE_REGEX = '#^\h*\R\h*\R\s*(?<text>\S.*)$#s';
    public function __construct(DeadReturnTagValueNodeAnalyzer $deadReturnTagValueNodeAnalyzer)
    {
        $this->deadReturnTagValueNodeAnalyzer = $deadReturnTagValueNodeAnalyzer;
    }
    /**
     * @param \PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_ $functionLike
     */
    public function removeReturnTagIfUseless(PhpDocInfo $phpDocInfo, $functionLike): bool
    {
        // remove existing type
        $returnTagValueNode = $phpDocInfo->getReturnTagValue();
        if (!$returnTagValueNode instanceof ReturnTagValueNode) {
            return \false;
        }
        $textBelow = $this->matchTextBelowEmptyLine($returnTagValueNode);
        if ($textBelow !== null) {
            $returnTagValueNode = new ReturnTagValueNode($returnTagValueNode->type, '');
        }
        $isReturnTagValueDead = $this->deadReturnTagValueNodeAnalyzer->isDead($returnTagValueNode, $functionLike);
        if (!$isReturnTagValueDead) {
            return \false;
        }
        if ($textBelow !== null) {
            $this->addTextAboveFirstTag($phpDocInfo, $textBelow);
        }
        $phpDocInfo->removeByType(ReturnTagValueNode::class);
        return \true;
    }
    /**
     * The parser reads text below an empty line as the tag description, but it describes the method
     */
    private function matchTextBelowEmptyLine(ReturnTagValueNode $returnTagValueNode): ?string
    {
        $match = Strings::match($returnTagValueNode->description, self::TEXT_BELOW_EMPTY_LINE_REGEX);
        return $match === null ? null : rtrim((string) $match['text']);
    }
    /**
     * Left in place, the text would become the description of the tag above
     */
    private function addTextAboveFirstTag(PhpDocInfo $phpDocInfo, string $text): void
    {
        $phpDocNode = $phpDocInfo->getPhpDocNode();
        foreach ($phpDocNode->children as $position => $phpDocChildNode) {
            if (!$phpDocChildNode instanceof PhpDocTagNode) {
                continue;
            }
            $newNodes = [new PhpDocTextNode($text), new PhpDocTextNode('')];
            $previousNode = $phpDocNode->children[$position - 1] ?? null;
            if ($previousNode !== null && (!$previousNode instanceof PhpDocTextNode || trim($previousNode->text) !== '')) {
                array_unshift($newNodes, new PhpDocTextNode(''));
            }
            array_splice($phpDocNode->children, $position, 0, $newNodes);
            return;
        }
    }
}
