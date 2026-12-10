<?php

declare (strict_types=1);
namespace Rector\Doctrine\Collection22\Rector;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\IsSuperTypeOfResult;
use PHPStan\Type\ObjectType;
use Rector\Doctrine\Enum\DoctrineClass;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Doctrine\Tests\Collection22\Rector\CriteriaOrderingConstantsDeprecations\CriteriaOrderingConstantDeprecationRectorTest
 */
final class CriteriaOrderingConstantsDeprecationRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ObjectType $criteriaObjectType;
    public function __construct()
    {
        $this->criteriaObjectType = new ObjectType(DoctrineClass::COLLECTIONS_CRITERIA);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/collections', '>=2.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace ASC/DESC with enum Ordering in Criteria::orderBy method call and new Criteria() orderings, and remove usage of Criteria::ASC and Criteria::DESC constants elsewhere', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\Common\Collections\Criteria;

$criteria = new Criteria();
$criteria->orderBy(['someProperty' => 'ASC', 'anotherProperty' => 'DESC']);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\Common\Collections\Criteria;

$criteria = new Criteria();
$criteria->orderBy(['someProperty' => \Doctrine\Common\Collections\Order::Ascending, 'anotherProperty' => \Doctrine\Common\Collections\Order::Descending]);
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\Common\Collections\Criteria;

$query->addOrderBy('something', Criteria::ASC);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\Common\Collections\Criteria;

$query->addOrderBy('something', 'ASC');
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, New_::class, ClassConstFetch::class];
    }
    /**
     * @param MethodCall|New_|ClassConstFetch $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof ClassConstFetch) {
            return $this->refactorClassConstFetch($node);
        }
        if ($node instanceof New_) {
            return $this->refactorNew($node);
        }
        return $this->refactorMethodCall($node);
    }
    private function refactorClassConstFetch(ClassConstFetch $classConstFetch): ?Node
    {
        if (!$this->isNames($classConstFetch->name, ['ASC', 'DESC'])) {
            return null;
        }
        if (!$classConstFetch->class instanceof Name) {
            return null;
        }
        if (!$this->criteriaObjectType->isSuperTypeOf(new ObjectType($classConstFetch->class->toCodeString()))->yes()) {
            return null;
        }
        /** @var "ASC"|"DESC" $constantName */
        $constantName = $this->getName($classConstFetch->name);
        switch ($constantName) {
            case 'ASC':
                return new String_('ASC');
            case 'DESC':
                return new String_('DESC');
        }
    }
    private function refactorMethodCall(MethodCall $methodCall): ?Node
    {
        if (!$this->isName($methodCall->name, 'orderBy')) {
            return null;
        }
        if ($methodCall->isPartialFunctionApplication()) {
            return null;
        }
        if (!$this->criteriaObjectType->isSuperTypeOf($this->nodeTypeResolver->getType($methodCall->var))->yes()) {
            return null;
        }
        $args = $methodCall->getArgs();
        if (count($args) < 1) {
            return null;
        }
        return $this->refactorOrderingsArg($args[0]) ? $methodCall : null;
    }
    private function refactorNew(New_ $new): ?Node
    {
        if ($new->isPartialFunctionApplication()) {
            return null;
        }
        if (!$this->isObjectType($new->class, $this->criteriaObjectType)) {
            return null;
        }
        $orderingsArg = $new->getArgs()[1] ?? null;
        if (!$orderingsArg instanceof Arg) {
            return null;
        }
        return $this->refactorOrderingsArg($orderingsArg) ? $new : null;
    }
    private function refactorOrderingsArg(Arg $arg): bool
    {
        if (!$arg->value instanceof Array_) {
            return \false;
        }
        $nodeHasChange = \false;
        $newItems = [];
        foreach ($arg->value->items as $item) {
            if ($item === null) {
                $newItems[] = $item;
                continue;
            }
            if ($item->value instanceof String_ && in_array($v = strtoupper($item->value->value), ['ASC', 'DESC'], \true)) {
                $newItems[] = $this->buildArrayItem($v, $item->key);
                $nodeHasChange = \true;
            } elseif ($item->value instanceof ClassConstFetch && $item->value->class instanceof Name && $this->criteriaObjectType->isSuperTypeOf(new ObjectType($item->value->class->toString())) instanceof IsSuperTypeOfResult && $item->value->name instanceof Identifier && in_array($v = strtoupper((string) $item->value->name), ['ASC', 'DESC'], \true)) {
                $newItems[] = $this->buildArrayItem($v, $item->key);
                $nodeHasChange = \true;
            } elseif (($direction = $this->matchOrderEnumValue($item->value)) !== null) {
                $newItems[] = $this->buildArrayItem($direction, $item->key);
                $nodeHasChange = \true;
            } else {
                $newItems[] = $item;
            }
        }
        if (!$nodeHasChange) {
            return \false;
        }
        $arg->value = new Array_($newItems);
        return \true;
    }
    /**
     * Order::Ascending->value is a plain string, which collections 3 no longer accepts
     *
     * @return 'ASC'|'DESC'|null
     */
    private function matchOrderEnumValue(Expr $expr): ?string
    {
        if (!$expr instanceof PropertyFetch || !$this->isName($expr->name, 'value')) {
            return null;
        }
        if (!$expr->var instanceof ClassConstFetch || !$this->isName($expr->var->class, DoctrineClass::ORDER)) {
            return null;
        }
        switch ($this->getName($expr->var->name)) {
            case 'Ascending':
                return 'ASC';
            case 'Descending':
                return 'DESC';
            default:
                return null;
        }
    }
    /**
     * @param 'ASC'|'DESC' $direction
     */
    private function buildArrayItem(string $direction, ?\PhpParser\Node\Expr $key): ArrayItem
    {
        $classConstFetch = $this->nodeFactory->createClassConstFetch(DoctrineClass::ORDER, (function () use ($direction) {
            switch ($direction) {
                case 'ASC':
                    return 'Ascending';
                case 'DESC':
                    return 'Descending';
            }
        })());
        return new ArrayItem($classConstFetch, $key);
    }
}
