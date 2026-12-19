<?php

declare (strict_types=1);
namespace Rector\Php82\Rector\Encapsed;

use RectorPrefix202612\Nette\Utils\Strings;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Scalar\InterpolatedString;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php82\Rector\Encapsed\VariableInStringInterpolationFixerRector\VariableInStringInterpolationFixerRectorTest
 */
final class VariableInStringInterpolationFixerRector extends AbstractRector implements MinPhpVersionInterface
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated `${var}` to `{$var}`', [new CodeSample(<<<'CODE_SAMPLE'
$c = "football";
echo "I like playing ${c}";
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$c = "football";
echo "I like playing {$c}";
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [InterpolatedString::class];
    }
    /**
     * @param InterpolatedString $node
     */
    public function refactor(Node $node): ?Node
    {
        $oldTokens = $this->getFile()->getOldTokens();
        $hasChanged = \false;
        foreach ($node->parts as $key => $part) {
            if (!$part instanceof Variable && (!$part instanceof ArrayDimFetch || !$part->var instanceof Variable)) {
                continue;
            }
            $startTokenPos = $part->getStartTokenPos();
            if (!isset($oldTokens[$startTokenPos])) {
                continue;
            }
            if ((string) $oldTokens[$startTokenPos] !== '${') {
                continue;
            }
            // a literal "$" right before "{$" would make a variable-variable, e.g. "$${price}" to "${$price}"
            $previousPart = $node->parts[$key - 1] ?? null;
            if ($previousPart instanceof InterpolatedStringPart && isset($oldTokens[$previousPart->getEndTokenPos()])) {
                $previousToken = $oldTokens[$previousPart->getEndTokenPos()];
                $previousToken->text = Strings::replace($previousToken->text, '#(?<!\\\\)((?:\\\\\\\\)*)\$$#D', '$1\\\\$');
            }
            if ($part instanceof Variable) {
                $part->setAttribute(AttributeKey::ORIGINAL_NODE, null);
            } else {
                $oldTokens[$startTokenPos]->text = '{$';
            }
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_82;
    }
}
