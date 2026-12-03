<?php

declare (strict_types=1);
namespace Rector\Pest\Pest30\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Pest\Tests\Pest30\Rector\MethodCall\ThemeToPrinterRector\ThemeToPrinterRectorTest
 */
final class ThemeToPrinterRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('pestphp/pest', '>=3.0.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change pest()->theme() to pest()->printer(), renamed in Pest 3.0.3', [new CodeSample(<<<'CODE_SAMPLE'
pest()->theme()->compact();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
pest()->printer()->compact();
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if (!$this->isName($node->name, 'theme')) {
            return null;
        }
        if (!$node->var instanceof FuncCall || !$this->isName($node->var, 'pest')) {
            return null;
        }
        $node->name = new Identifier('printer');
        return $node;
    }
}
