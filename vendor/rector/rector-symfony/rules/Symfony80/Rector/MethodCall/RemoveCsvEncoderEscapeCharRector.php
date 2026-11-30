<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#serializer
 * @see \Rector\Symfony\Tests\Symfony80\Rector\MethodCall\RemoveCsvEncoderEscapeCharRector\RemoveCsvEncoderEscapeCharRectorTest
 */
final class RemoveCsvEncoderEscapeCharRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/serializer', '>=7.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated CsvEncoder escape char context option and CsvEncoderContextBuilder::withEscapeChar() call', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Serializer\Encoder\CsvEncoder;

$csv = $encoder->encode($data, 'csv', [CsvEncoder::ESCAPE_CHAR_KEY => '\\', CsvEncoder::DELIMITER_KEY => ';']);
$context = $csvEncoderContextBuilder->withEscapeChar('\\')->toArray();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Serializer\Encoder\CsvEncoder;

$csv = $encoder->encode($data, 'csv', [CsvEncoder::DELIMITER_KEY => ';']);
$context = $csvEncoderContextBuilder->toArray();
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Array_::class, MethodCall::class];
    }
    /**
     * @param Array_|MethodCall $node
     */
    public function refactor(Node $node): ?Expr
    {
        if ($node instanceof MethodCall) {
            if (!$this->isName($node->name, 'withEscapeChar')) {
                return null;
            }
            if (!$this->isObjectType($node->var, new ObjectType('Symfony\Component\Serializer\Context\Encoder\CsvEncoderContextBuilder'))) {
                return null;
            }
            return $node->var;
        }
        $hasChanged = \false;
        foreach ($node->items as $key => $item) {
            if (!$item->key instanceof ClassConstFetch) {
                continue;
            }
            if (!$this->isName($item->key->class, 'Symfony\Component\Serializer\Encoder\CsvEncoder')) {
                continue;
            }
            if (!$this->isName($item->key->name, 'ESCAPE_CHAR_KEY')) {
                continue;
            }
            unset($node->items[$key]);
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        $node->items = array_values($node->items);
        return $node;
    }
}
