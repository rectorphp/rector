<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\Attribute;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use PHPStan\Reflection\MethodReflection;
use Rector\CodeQuality\NodeManipulator\NamedArgsSorter;
use Rector\NodeAnalyzer\ArgsAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodeQuality\Rector\Attribute\SortAttributeNamedArgsRector\SortAttributeNamedArgsRectorTest
 */
final class SortAttributeNamedArgsRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ArgsAnalyzer $argsAnalyzer;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private NamedArgsSorter $namedArgsSorter;
    public function __construct(ArgsAnalyzer $argsAnalyzer, ReflectionResolver $reflectionResolver, NamedArgsSorter $namedArgsSorter)
    {
        $this->argsAnalyzer = $argsAnalyzer;
        $this->reflectionResolver = $reflectionResolver;
        $this->namedArgsSorter = $namedArgsSorter;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Sort named arguments in PHP 8 attributes to match their declaration order', [new CodeSample(<<<'CODE_SAMPLE'
#[SomeAttribute(bar: $bar, foo: $foo)]
class SomeClass
{
}

#[Attribute]
class SomeAttribute
{
    public function __construct(public $foo, public $bar)
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
#[SomeAttribute(foo: $foo, bar: $bar)]
class SomeClass
{
}

#[Attribute]
class SomeAttribute
{
    public function __construct(public $foo, public $bar)
    {
    }
}
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [Attribute::class];
    }
    /**
     * @param Node\Attribute $node
     */
    public function refactor(Node $node): ?Node
    {
        $args = $node->args;
        if (count($args) <= 1) {
            return null;
        }
        if (!$this->argsAnalyzer->hasNamedArg($args)) {
            return null;
        }
        $functionLikeReflection = $this->reflectionResolver->resolveConstructorReflectionFromAttribute($node);
        if (!$functionLikeReflection instanceof MethodReflection) {
            return null;
        }
        $args = $this->namedArgsSorter->sortArgsToMatchReflectionParameters($args, $functionLikeReflection);
        if ($node->args === $args) {
            return null;
        }
        // the comment would end up next to another argument
        if ($this->hasCommentBehindArg($node)) {
            return null;
        }
        $node->args = $args;
        return $node;
    }
    /**
     * php-parser gives a comment behind an argument to the next one, or to none
     */
    private function hasCommentBehindArg(Attribute $attribute): bool
    {
        $previousEndTokenPos = $attribute->name->getEndTokenPos();
        foreach ($attribute->args as $arg) {
            if ($this->isCommentOnSameLine($previousEndTokenPos + 1, $arg->getStartTokenPos())) {
                return \true;
            }
            $previousEndTokenPos = $arg->getEndTokenPos();
        }
        return $this->isCommentOnSameLine($previousEndTokenPos + 1, $attribute->getEndTokenPos() + 1);
    }
    /**
     * Comment that ends its line, or stands before a comma or closing bracket
     */
    private function isCommentOnSameLine(int $startTokenPos, int $endTokenPos): bool
    {
        $oldTokens = $this->getFile()->getOldTokens();
        $hasComment = \false;
        for ($i = $startTokenPos; $i < $endTokenPos; ++$i) {
            $token = $oldTokens[$i];
            if ($token->is([\T_COMMENT, \T_DOC_COMMENT])) {
                $hasComment = \true;
            } elseif ($hasComment && $token->is([',', ')'])) {
                return \true;
            } elseif ($token->is(\T_WHITESPACE) && strpos($token->text, "\n") !== \false) {
                return $hasComment;
            }
        }
        return \false;
    }
}
