<?php

declare (strict_types=1);
namespace Rector\Php85\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\Mod;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Scalar\Int_;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see https://wiki.php.net/rfc/deprecations_php_8_5#deprecate_passing_integers_outside_the_interval_0_255_to_chr
 * @see \Rector\Tests\Php85\Rector\FuncCall\ChrArgModuloRector\ChrArgModuloRectorTest
 */
final class ChrArgModuloRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ValueResolver $valueResolver)
    {
        $this->valueResolver = $valueResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Wrap chr() argument with % 256 to avoid deprecated out-of-range integers', [new CodeSample(<<<'CODE_SAMPLE'
echo chr(300);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
echo chr(300 % 256);
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [FuncCall::class];
    }
    /**
     * @param FuncCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (!$this->isName($node, 'chr')) {
            return null;
        }
        $args = $node->getArgs();
        if (!isset($node->args[0])) {
            return null;
        }
        $argExpr = $args[0]->value;
        if ($argExpr instanceof Mod) {
            return null;
        }
        $value = $this->valueResolver->getValue($argExpr);
        if (!is_int($value)) {
            return null;
        }
        if ($value >= 0 && $value <= 255) {
            return null;
        }
        $mod = new Mod($argExpr, new Int_(256));
        // modulo keeps the sign of the dividend, so a negative value is still out of range
        $args[0]->value = $value % 256 < 0 ? new Plus($mod, new Int_(256)) : $mod;
        $node->args = $args;
        return $node;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_85;
    }
}
