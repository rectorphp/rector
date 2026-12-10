<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Type\ObjectType;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#expressionlanguage
 * @see \Rector\Symfony\Tests\Symfony80\Rector\MethodCall\LintNullNamesToIgnoreUnknownVariablesFlagRector\LintNullNamesToIgnoreUnknownVariablesFlagRectorTest
 */
final class LintNullNamesToIgnoreUnknownVariablesFlagRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ValueResolver $valueResolver)
    {
        $this->valueResolver = $valueResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/expression-language', '>=7.1');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace null names in ExpressionLanguage::lint() with IGNORE_UNKNOWN_VARIABLES flag', [new CodeSample(<<<'CODE_SAMPLE'
$expressionLanguage->lint($expression, null);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$expressionLanguage->lint($expression, [], \Symfony\Component\ExpressionLanguage\Parser::IGNORE_UNKNOWN_VARIABLES);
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
        if (!$this->isName($node->name, 'lint')) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        // with explicit flags, the null names would need to be merged into them
        if (count($node->args) !== 2 || !$node->args[1] instanceof Arg) {
            return null;
        }
        if ($node->args[1]->name instanceof Identifier || !$this->valueResolver->isNull($node->args[1]->value)) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Symfony\Component\ExpressionLanguage\ExpressionLanguage'))) {
            return null;
        }
        $node->args[1] = new Arg(new Array_());
        $node->args[2] = new Arg(new ClassConstFetch(new FullyQualified('Symfony\Component\ExpressionLanguage\Parser'), 'IGNORE_UNKNOWN_VARIABLES'));
        return $node;
    }
}
