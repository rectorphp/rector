<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\New_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/7.1/UPGRADE-7.1.md#validator
 * @see \Rector\Symfony\Tests\Symfony80\Rector\New_\AddRequireTldToUrlConstraintRector\AddRequireTldToUrlConstraintRectorTest
 */
final class AddRequireTldToUrlConstraintRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @var string
     */
    private const URL_CLASS = 'Symfony\Component\Validator\Constraints\Url';
    /**
     * @var string
     */
    private const REQUIRE_TLD = 'requireTld';
    /**
     * Position of $requireTld in Url::__construct()
     * @var int
     */
    private const REQUIRE_TLD_POSITION = 7;
    public function __construct(ValueResolver $valueResolver)
    {
        $this->valueResolver = $valueResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/validator', '>=7.1 <8.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add explicit "requireTld: false" to the Url constraint, to keep the current behavior once the default changes to true', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints\Url;

$constraint = new Url(message: 'Invalid URL');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints\Url;

$constraint = new Url(message: 'Invalid URL', requireTld: false);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [New_::class, Attribute::class];
    }
    /**
     * @param New_|Attribute $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof New_) {
            if ($node->isPartialFunctionApplication() || !$this->isName($node->class, self::URL_CLASS)) {
                return null;
            }
        } elseif (!$this->isName($node->name, self::URL_CLASS)) {
            return null;
        }
        $falseConstFetch = new ConstFetch(new Name('false'));
        foreach ($node->args as $position => $arg) {
            if (!$arg instanceof Arg || $arg->unpack) {
                return null;
            }
            if ($arg->name instanceof Identifier) {
                if ($arg->name->toString() === self::REQUIRE_TLD) {
                    return null;
                }
                continue;
            }
            if ($position >= self::REQUIRE_TLD_POSITION) {
                return null;
            }
        }
        $firstArg = $node->args[0] ?? null;
        if ($firstArg instanceof Arg && $this->isOptionsArg($firstArg)) {
            if (!$firstArg->value instanceof Array_) {
                return null;
            }
            foreach ($firstArg->value->items as $item) {
                if ($item->unpack || !$item->key instanceof Expr) {
                    return null;
                }
                if ($this->valueResolver->isValue($item->key, self::REQUIRE_TLD)) {
                    return null;
                }
            }
            $firstArg->value->items[] = new ArrayItem($falseConstFetch, new String_(self::REQUIRE_TLD));
            return $node;
        }
        $node->args[] = new Arg($falseConstFetch, \false, \false, [], new Identifier(self::REQUIRE_TLD));
        return $node;
    }
    private function isOptionsArg(Arg $arg): bool
    {
        if ($arg->name instanceof Identifier) {
            return $arg->name->toString() === 'options';
        }
        return !$this->valueResolver->isNull($arg->value);
    }
}
