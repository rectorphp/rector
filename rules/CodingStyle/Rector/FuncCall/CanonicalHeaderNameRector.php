<?php

declare (strict_types=1);
namespace Rector\CodingStyle\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodingStyle\Rector\FuncCall\CanonicalHeaderNameRector\CanonicalHeaderNameRectorTest
 */
final class CanonicalHeaderNameRector extends AbstractRector
{
    /**
     * Lowercase HTTP token characters, see RFC 9110 section 5.6.2
     * @var string
     */
    private const LOWERCASE_TOKEN_REGEX = '#^[a-z0-9!\#$%&\'*+.^_`|~-]+$#';
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change lowercase header names passed to header() to their canonical form, which saves a conversion on SAPIs such as FrankenPHP', [new CodeSample(<<<'CODE_SAMPLE'
header('x-request-id: ' . $id);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
header('X-Request-Id: ' . $id);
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
        if (!$this->isName($node, 'header')) {
            return null;
        }
        $args = $node->getArgs();
        if (!isset($args[0]) || $args[0]->name instanceof Identifier) {
            return null;
        }
        $head = $this->resolveHead($args[0]->value);
        if (!$head instanceof Node) {
            return null;
        }
        $canonicalValue = $this->canonicalize($head->value);
        if ($canonicalValue === null) {
            return null;
        }
        $head->value = $canonicalValue;
        return $node;
    }
    /**
     * @return \PhpParser\Node\InterpolatedStringPart|\PhpParser\Node\Scalar\String_|null
     */
    private function resolveHead(Expr $expr)
    {
        while ($expr instanceof Concat) {
            $expr = $expr->left;
        }
        if ($expr instanceof String_) {
            return $expr;
        }
        if ($expr instanceof InterpolatedString) {
            return $this->resolveInterpolatedHead($expr);
        }
        return null;
    }
    private function resolveInterpolatedHead(InterpolatedString $interpolatedString): ?InterpolatedStringPart
    {
        if ($interpolatedString->getAttribute(AttributeKey::KIND) === String_::KIND_HEREDOC) {
            return null;
        }
        $firstPart = $interpolatedString->parts[0];
        if (!$firstPart instanceof InterpolatedStringPart) {
            return null;
        }
        // a changed part is printed without escaping, so "etag: \"$id\"" would become invalid code
        if ($firstPart->getAttribute(AttributeKey::RAW_VALUE) !== $firstPart->value) {
            return null;
        }
        return $firstPart;
    }
    private function canonicalize(string $header): ?string
    {
        $colonPosition = strpos($header, ':');
        if ($colonPosition === \false) {
            return null;
        }
        $name = (string) substr($header, 0, $colonPosition);
        if (preg_match(self::LOWERCASE_TOKEN_REGEX, $name) !== 1) {
            return null;
        }
        $canonicalName = ucwords($name, '-');
        if ($canonicalName === $name) {
            return null;
        }
        return $canonicalName . substr($header, $colonPosition);
    }
}
