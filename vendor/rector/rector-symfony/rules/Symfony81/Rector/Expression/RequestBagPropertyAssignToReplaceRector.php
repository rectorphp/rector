<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony81\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.1/UPGRADE-8.1.md#httpfoundation
 * @see \Rector\Symfony\Tests\Symfony81\Rector\Expression\RequestBagPropertyAssignToReplaceRector\RequestBagPropertyAssignToReplaceRectorTest
 */
final class RequestBagPropertyAssignToReplaceRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * Header bags are left out, as their replace() keeps cookies and cache-control state, unlike a new instance
     *
     * @var array<string, string>
     */
    private const BAG_CLASS_BY_PROPERTY = ['attributes' => 'Symfony\Component\HttpFoundation\ParameterBag', 'request' => 'Symfony\Component\HttpFoundation\InputBag', 'query' => 'Symfony\Component\HttpFoundation\InputBag', 'cookies' => 'Symfony\Component\HttpFoundation\InputBag', 'server' => 'Symfony\Component\HttpFoundation\ServerBag', 'files' => 'Symfony\Component\HttpFoundation\FileBag'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/http-foundation', '>=8.1');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated assign of a new bag to Request bag property with replace() call on the existing bag', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;

function run(Request $request)
{
    $request->query = new InputBag(['page' => 2]);
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;

function run(Request $request)
{
    $request->query->replace(['page' => 2]);
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class];
    }
    /**
     * @param Expression $node
     */
    public function refactor(Node $node): ?Expression
    {
        if (!$node->expr instanceof Assign) {
            return null;
        }
        $assign = $node->expr;
        if (!$assign->var instanceof PropertyFetch || !$assign->expr instanceof New_) {
            return null;
        }
        $propertyName = $this->getName($assign->var->name);
        if ($propertyName === null || !isset(self::BAG_CLASS_BY_PROPERTY[$propertyName])) {
            return null;
        }
        if (!$this->isName($assign->expr->class, self::BAG_CLASS_BY_PROPERTY[$propertyName])) {
            return null;
        }
        if (!$this->isObjectType($assign->var->var, new ObjectType('Symfony\Component\HttpFoundation\Request'))) {
            return null;
        }
        // test doubles skip the constructor, so the bag property is not initialized to call replace() on
        if ($this->isObjectType($assign->var->var, new ObjectType('PHPUnit\Framework\MockObject\Stub'))) {
            return null;
        }
        $args = $assign->expr->getArgs();
        if (count($args) !== count($assign->expr->args) || count($args) > 1) {
            return null;
        }
        if ($args === []) {
            $args = [new Arg(new Array_())];
        } elseif ($args[0]->unpack || $args[0]->name !== null) {
            return null;
        }
        $node->expr = new MethodCall($assign->var, 'replace', $args);
        return $node;
    }
}
