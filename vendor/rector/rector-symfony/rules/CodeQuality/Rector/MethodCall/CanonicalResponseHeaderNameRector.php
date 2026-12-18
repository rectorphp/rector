<?php

declare (strict_types=1);
namespace Rector\Symfony\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\CodeQuality\Enum\ResponseClass;
use Rector\Symfony\Enum\SymfonyClass;
/**
 * @see \Rector\Symfony\Tests\CodeQuality\Rector\MethodCall\CanonicalResponseHeaderNameRector\CanonicalResponseHeaderNameRectorTest
 */
final class CanonicalResponseHeaderNameRector extends AbstractRector
{
    /**
     * Lowercase HTTP token characters, see RFC 9110 section 5.6.2
     * @var string
     */
    private const LOWERCASE_TOKEN_REGEX = '#^[a-z0-9!\#$%&\'*+.^_`|~-]+$#';
    /**
     * EventStreamResponse is left out, as it merges its default headers by case-sensitive name
     *
     * @var string[]
     */
    private const RESPONSE_CLASSES = [ResponseClass::BASIC, ResponseClass::BINARY_FILE, ResponseClass::JSON, ResponseClass::REDIRECT, ResponseClass::STREAMED];
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change lowercase response header names to their canonical form, which saves a conversion on SAPIs such as FrankenPHP', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\HttpFoundation\Response;

final class SomeController
{
    public function run(Response $response)
    {
        $response->headers->set('x-request-id', 'abc');
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\HttpFoundation\Response;

final class SomeController
{
    public function run(Response $response)
    {
        $response->headers->set('X-Request-Id', 'abc');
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
        return [MethodCall::class, New_::class];
    }
    /**
     * @param MethodCall|New_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $nameExprs = $node instanceof New_ ? $this->resolveNewNameExprs($node) : $this->resolveMethodCallNameExprs($node);
        $lowercaseNames = array_filter($nameExprs, \Closure::fromCallable([$this, 'isLowercaseName']));
        if ($lowercaseNames === []) {
            return null;
        }
        if ($node instanceof MethodCall && !$this->isObjectType($node->var, new ObjectType(SymfonyClass::RESPONSE_HEADER_BAG))) {
            return null;
        }
        foreach ($lowercaseNames as $lowercaseName) {
            $lowercaseName->value = ucwords($lowercaseName->value, '-');
        }
        return $node;
    }
    /**
     * @return String_[]
     */
    private function resolveNewNameExprs(New_ $new): array
    {
        if (!$this->isNames($new->class, self::RESPONSE_CLASSES)) {
            return [];
        }
        return $this->resolveArrayKeys($new->getArg('headers', 2));
    }
    /**
     * @return String_[]
     */
    private function resolveMethodCallNameExprs(MethodCall $methodCall): array
    {
        if ($this->isName($methodCall->name, 'add')) {
            return $this->resolveArrayKeys($methodCall->getArg('headers', 0));
        }
        if (!$this->isName($methodCall->name, 'set')) {
            return [];
        }
        $keyArg = $methodCall->getArg('key', 0);
        if (!$keyArg instanceof Arg || !$keyArg->value instanceof String_) {
            return [];
        }
        return [$keyArg->value];
    }
    /**
     * @return String_[]
     */
    private function resolveArrayKeys(?Arg $arg): array
    {
        if (!$arg instanceof Arg || !$arg->value instanceof Array_) {
            return [];
        }
        $keys = [];
        foreach ($arg->value->items as $arrayItem) {
            if ($arrayItem->key instanceof String_) {
                $keys[] = $arrayItem->key;
            }
        }
        return $keys;
    }
    private function isLowercaseName(String_ $string): bool
    {
        if (preg_match(self::LOWERCASE_TOKEN_REGEX, $string->value) !== 1) {
            return \false;
        }
        return ucwords($string->value, '-') !== $string->value;
    }
}
