<?php

declare (strict_types=1);
namespace Rector\Php85\Rector\ArrayDimFetch;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\TypeCombinator;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see https://wiki.php.net/rfc/deprecations_php_8_5#deprecate_using_values_null_as_an_array_offset_and_when_calling_array_key_exists
 * @see \Rector\Tests\Php85\Rector\ArrayDimFetch\NullArrayOffsetToEmptyStringRector\NullArrayOffsetToEmptyStringRectorTest
 */
final class NullArrayOffsetToEmptyStringRector extends AbstractRector implements MinPhpVersionInterface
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
        return new RuleDefinition('Replace null used as an array offset with an empty string', [new CodeSample(<<<'CODE_SAMPLE'
function run(array $items, ?string $name)
{
    return $items[$name];
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
function run(array $items, ?string $name)
{
    return $items[$name ?? ''];
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ArrayDimFetch::class, ArrayItem::class];
    }
    /**
     * @param ArrayDimFetch|ArrayItem $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof ArrayItem) {
            if (!$node->key instanceof Expr) {
                return null;
            }
            $offset = $this->refactorOffset($node->key);
            if (!$offset instanceof Expr) {
                return null;
            }
            $node->key = $offset;
            return $node;
        }
        if (!$node->dim instanceof Expr) {
            return null;
        }
        $offset = $this->refactorOffset($node->dim);
        if (!$offset instanceof Expr) {
            return null;
        }
        // ArrayAccess object can handle null on its own
        if (!$this->getNativeType($node->var)->isArray()->yes()) {
            return null;
        }
        $node->dim = $offset;
        return $node;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_85;
    }
    private function refactorOffset(Expr $expr): ?Expr
    {
        if ($expr instanceof String_) {
            return null;
        }
        if ($this->valueResolver->isNull($expr)) {
            return new String_('');
        }
        $offsetType = $this->getNativeType($expr);
        // the value can still be changed in a way PHPStan does not see, e.g. by another closure or method call
        if ($offsetType->isNull()->yes()) {
            return new Coalesce($expr, new String_(''));
        }
        if (!TypeCombinator::containsNull($offsetType)) {
            return null;
        }
        if (!TypeCombinator::removeNull($offsetType)->isString()->yes()) {
            return null;
        }
        // docblock can narrow null away, e.g. by conditional @return
        if (!TypeCombinator::containsNull($this->getType($expr))) {
            return null;
        }
        return new Coalesce($expr, new String_(''));
    }
}
