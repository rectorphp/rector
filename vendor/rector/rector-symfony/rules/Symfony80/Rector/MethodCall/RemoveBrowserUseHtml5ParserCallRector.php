<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeVisitor;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#browserkit
 * @see \Rector\Symfony\Tests\Symfony80\Rector\MethodCall\RemoveBrowserUseHtml5ParserCallRector\RemoveBrowserUseHtml5ParserCallRectorTest
 */
final class RemoveBrowserUseHtml5ParserCallRector extends AbstractRector implements ComposerPackageConstraintInterface, MinPhpVersionInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/browser-kit', '>=7.4');
    }
    /**
     * Below PHP 8.4 the flag still switches between libxml and masterminds/html5 parser
     */
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_84;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated AbstractBrowser::useHtml5Parser() call, the native HTML5 parser is always used', [new CodeSample(<<<'CODE_SAMPLE'
$client->useHtml5Parser(false);
$client->useHtml5Parser(false)->request('GET', '/');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$client->request('GET', '/');
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class, MethodCall::class];
    }
    /**
     * @param Expression|MethodCall $node
     * @return int|\PhpParser\Node\Expr|null
     */
    public function refactor(Node $node)
    {
        if ($node instanceof Expression) {
            // standalone call on a plain variable or property has no other effect
            if ($node->expr instanceof MethodCall && $this->isUseHtml5ParserCall($node->expr) && ($node->expr->var instanceof Variable || $node->expr->var instanceof PropertyFetch || $node->expr->var instanceof StaticPropertyFetch)) {
                return NodeVisitor::REMOVE_NODE;
            }
            return null;
        }
        if (!$this->isUseHtml5ParserCall($node)) {
            return null;
        }
        return $node->var;
    }
    private function isUseHtml5ParserCall(MethodCall $methodCall): bool
    {
        if (!$this->isName($methodCall->name, 'useHtml5Parser')) {
            return \false;
        }
        return $this->isObjectType($methodCall->var, new ObjectType('Symfony\Component\BrowserKit\AbstractBrowser'));
    }
}
