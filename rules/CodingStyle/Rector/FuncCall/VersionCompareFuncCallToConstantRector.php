<?php

declare (strict_types=1);
namespace Rector\CodingStyle\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Greater;
use PhpParser\Node\Expr\BinaryOp\GreaterOrEqual;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BinaryOp\Smaller;
use PhpParser\Node\Expr\BinaryOp\SmallerOrEqual;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodingStyle\Rector\FuncCall\VersionCompareFuncCallToConstantRector\VersionCompareFuncCallToConstantRectorTest
 */
final class VersionCompareFuncCallToConstantRector extends AbstractRector
{
    /**
     * @var array<string, class-string<BinaryOp>>
     */
    private const OPERATOR_TO_COMPARISON = ['=' => Identical::class, '==' => Identical::class, 'eq' => Identical::class, '!=' => NotIdentical::class, '<>' => NotIdentical::class, 'ne' => NotIdentical::class, '>' => Greater::class, 'gt' => Greater::class, '<' => Smaller::class, 'lt' => Smaller::class, '>=' => GreaterOrEqual::class, 'ge' => GreaterOrEqual::class, '<=' => SmallerOrEqual::class, 'le' => SmallerOrEqual::class];
    /**
     * @var string
     */
    private const FULL_VERSION_REGEX = '#^\d+\.\d+\.\d+$#';
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes use of call to version compare function to use of PHP version constant', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        version_compare(PHP_VERSION, '5.3.0', '<');
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        PHP_VERSION_ID < 50300;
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
        return [FuncCall::class];
    }
    /**
     * @param FuncCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isName($node, 'version_compare')) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (count($node->getRawArgs()) !== 3) {
            return null;
        }
        $args = $node->getArgs();
        if (!$this->isPhpVersionConstant($args[0]->value) && !$this->isPhpVersionConstant($args[1]->value)) {
            return null;
        }
        $left = $this->getNewNodeForArg($args[0]->value);
        $right = $this->getNewNodeForArg($args[1]->value);
        if (!$left instanceof Expr) {
            return null;
        }
        if (!$right instanceof Expr) {
            return null;
        }
        /** @var String_ $operator */
        $operator = $args[2]->value;
        $comparisonClass = self::OPERATOR_TO_COMPARISON[$operator->value];
        if (!$this->isComparisonSafe($args[0]->value, $args[1]->value, $comparisonClass)) {
            return null;
        }
        return new $comparisonClass($left, $right);
    }
    /**
     * Short or suffixed version, e.g. "7.4" or "8.0-dev", is lower than "7.4.0" in version_compare()
     *
     * @param class-string<BinaryOp> $comparisonClass
     */
    private function isComparisonSafe(Expr $left, Expr $right, string $comparisonClass): bool
    {
        if ($right instanceof String_ && !$this->isFullVersion($right->value)) {
            return in_array($comparisonClass, [Smaller::class, GreaterOrEqual::class], \true);
        }
        if ($left instanceof String_ && !$this->isFullVersion($left->value)) {
            return in_array($comparisonClass, [Greater::class, SmallerOrEqual::class], \true);
        }
        return \true;
    }
    private function isFullVersion(string $version): bool
    {
        return preg_match(self::FULL_VERSION_REGEX, $version) === 1;
    }
    private function isPhpVersionConstant(Expr $expr): bool
    {
        if (!$expr instanceof ConstFetch) {
            return \false;
        }
        return $expr->name->toString() === 'PHP_VERSION';
    }
    /**
     * @return \PhpParser\Node\Expr\ConstFetch|\PhpParser\Node\Scalar\Int_|null
     */
    private function getNewNodeForArg(Expr $expr)
    {
        if ($this->isPhpVersionConstant($expr)) {
            return new ConstFetch(new Name('PHP_VERSION_ID'));
        }
        return $this->getVersionNumberFormVersionString($expr);
    }
    private function getVersionNumberFormVersionString(Expr $expr): ?Int_
    {
        if (!$expr instanceof String_) {
            return null;
        }
        $versionParts = explode('.', $expr->value);
        if (count($versionParts) > 3) {
            return null;
        }
        return new Int_($this->createVersionId($versionParts));
    }
    /**
     * @param string[] $versionParts
     */
    private function createVersionId(array $versionParts): int
    {
        return (int) $versionParts[0] * 10000 + (int) ($versionParts[1] ?? 0) * 100 + (int) ($versionParts[2] ?? 0);
    }
}
