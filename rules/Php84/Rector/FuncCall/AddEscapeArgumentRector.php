<?php

declare (strict_types=1);
namespace Rector\Php84\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php84\Rector\FuncCall\AddEscapeArgumentRector\AddEscapeArgumentRectorTest
 */
final class AddEscapeArgumentRector extends AbstractRector implements MinPhpVersionInterface
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add escape argument on CSV function calls', [new CodeSample(<<<'CODE_SAMPLE'
str_getcsv($string, separator: ',', enclosure: '"');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
str_getcsv($string, separator: ',', enclosure: '"', escape: '\\');
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [FuncCall::class, MethodCall::class];
    }
    /**
     * @param FuncCall|MethodCall $node
     * @return \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|null
     */
    public function refactor(Node $node)
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if ($node instanceof FuncCall) {
            if (!$this->isNames($node, ['fputcsv', 'fgetcsv', 'str_getcsv'])) {
                return null;
            }
            if ($this->shouldSkipNamedArg($node)) {
                return null;
            }
            $name = $this->getName($node);
            if (in_array($name, ['fputcsv', 'fgetcsv'], \true) && $node->getArg('escape', 4) instanceof Arg) {
                return null;
            }
            if ($name === 'str_getcsv' && $node->getArg('escape', 3) instanceof Arg) {
                return null;
            }
            $node->args[count($node->getArgs())] = new Arg(new String_('\\'), \false, \false, [], new Identifier('escape'));
            return $node;
        }
        $name = $this->getName($node->name);
        if (!in_array($name, ['setCsvControl', 'fputcsv', 'fgetcsv'], \true)) {
            return null;
        }
        if ($this->shouldSkipNamedArg($node)) {
            return null;
        }
        if (in_array($name, ['setCsvControl', 'fgetcsv'], \true) && $node->getArg('escape', 2) instanceof Arg) {
            return null;
        }
        if ($name === 'fputcsv' && $node->getArg('escape', 3) instanceof Arg) {
            return null;
        }
        if (!(new ObjectType('SplFileObject'))->isSuperTypeOf($this->getNativeType($node->var))->yes()) {
            return null;
        }
        $node->args[count($node->getArgs())] = new Arg(new String_('\\'), \false, \false, [], new Identifier('escape'));
        return $node;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_84;
    }
    /**
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall $node
     */
    private function shouldSkipNamedArg($node): bool
    {
        $found = \false;
        foreach ($node->getArgs() as $arg) {
            if ($arg->name instanceof Identifier && $arg->name->toString() === 'escape') {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
