<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeVisitor;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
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
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    public function __construct(ReflectionResolver $reflectionResolver)
    {
        $this->reflectionResolver = $reflectionResolver;
    }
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
$defaultContext = ['csv_escape_char' => '\\', 'csv_delimiter' => ';'];
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Serializer\Encoder\CsvEncoder;

$csv = $encoder->encode($data, 'csv', [CsvEncoder::DELIMITER_KEY => ';']);
$context = $csvEncoderContextBuilder->toArray();
$defaultContext = ['csv_delimiter' => ';'];
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class, Array_::class, MethodCall::class];
    }
    /**
     * @param Expression|Array_|MethodCall $node
     * @return int|\PhpParser\Node\Expr|null
     */
    public function refactor(Node $node)
    {
        if ($node instanceof Expression) {
            // the builder is immutable, so a standalone call has no effect
            if ($node->expr instanceof MethodCall && $this->isWithEscapeCharCall($node->expr) && ($node->expr->var instanceof Variable || $node->expr->var instanceof PropertyFetch || $node->expr->var instanceof StaticPropertyFetch)) {
                return NodeVisitor::REMOVE_NODE;
            }
            return null;
        }
        if ($node instanceof MethodCall) {
            if (!$this->isWithEscapeCharCall($node)) {
                return null;
            }
            return $node->var;
        }
        $hasChanged = \false;
        foreach ($node->items as $key => $item) {
            if (!$this->isEscapeCharKey($item->key)) {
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
    private function isWithEscapeCharCall(MethodCall $methodCall): bool
    {
        if (!$this->isName($methodCall->name, 'withEscapeChar')) {
            return \false;
        }
        return $this->isObjectType($methodCall->var, new ObjectType('Symfony\Component\Serializer\Context\Encoder\CsvEncoderContextBuilder'));
    }
    private function isEscapeCharKey(?Expr $expr): bool
    {
        if ($expr instanceof String_) {
            return $expr->value === 'csv_escape_char';
        }
        if (!$expr instanceof ClassConstFetch || !$this->isName($expr->name, 'ESCAPE_CHAR_KEY')) {
            return \false;
        }
        if ($this->isName($expr->class, 'Symfony\Component\Serializer\Encoder\CsvEncoder')) {
            return \true;
        }
        // self:: or static:: inside a CsvEncoder subclass
        if (!$expr->class instanceof Name || !in_array($expr->class->toLowerString(), ['self', 'static'], \true)) {
            return \false;
        }
        $classReflection = $this->reflectionResolver->resolveClassReflection($expr);
        return $classReflection instanceof ClassReflection && $classReflection->is('Symfony\Component\Serializer\Encoder\CsvEncoder');
    }
}
