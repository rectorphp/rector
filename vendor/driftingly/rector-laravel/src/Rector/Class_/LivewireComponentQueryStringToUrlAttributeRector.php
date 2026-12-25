<?php

namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Property;
use PHPStan\Type\ObjectType;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\LivewireComponentQueryStringToUrlAttributeRector\LivewireComponentQueryStringToUrlAttributeRectorTest;
/**
 * @see LivewireComponentQueryStringToUrlAttributeRectorTest
 */
final class LivewireComponentQueryStringToUrlAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private PhpAttributeAnalyzer $phpAttributeAnalyzer;
    /**
     * @var string
     */
    private const URL_ATTRIBUTE = 'RectorPrefix202612\Livewire\Attributes\Url';
    /**
     * @var string
     */
    private const COMPONENT_CLASS = 'RectorPrefix202612\Livewire\Component';
    /**
     * @var string
     */
    private const QUERY_STRING_PROPERTY_NAME = 'queryString';
    public function __construct(PhpAttributeAnalyzer $phpAttributeAnalyzer)
    {
        $this->phpAttributeAnalyzer = $phpAttributeAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Converts the $queryString property of a Livewire component to use the Url Attribute', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Component;

class MyComponent extends Component
{
    public string $something = '';

    public string $another = '';

    protected $queryString = [
        'something',
        'another',
    ];
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Component;

class MyComponent extends Component
{
    #[\Livewire\Attributes\Url(history: true)]
    public string $something = '';

    #[\Livewire\Attributes\Url(history: true)]
    public string $another = '';
}
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }
    /**
     * @param  Class_  $node
     */
    public function refactor(Node $node): ?Class_
    {
        if (!$this->isObjectType($node, new ObjectType(self::COMPONENT_CLASS))) {
            return null;
        }
        $queryStringProperty = null;
        foreach ($node->stmts as $stmt) {
            if ($stmt instanceof Property && $this->isName($stmt, self::QUERY_STRING_PROPERTY_NAME)) {
                $queryStringProperty = $stmt;
            }
        }
        if (!$queryStringProperty instanceof Property) {
            return null;
        }
        // find the properties and add the attribute
        $urlPropertyNames = $this->findQueryStringProperties($queryStringProperty, $node);
        if ($urlPropertyNames === []) {
            return null;
        }
        $propertyNodes = [];
        foreach ($node->stmts as $stmt) {
            if ($stmt instanceof Property && $this->isNames($stmt, array_keys((array) $urlPropertyNames))) {
                $propertyNodes[] = $stmt;
            }
        }
        foreach ($propertyNodes as $propertyNode) {
            $args = $urlPropertyNames[$this->getName($propertyNode)] ?? [];
            $this->addUrlAttributeToProperty($propertyNode, $args);
        }
        // remove the query string property if now empty
        $this->attemptQueryStringRemoval($node, $queryStringProperty);
        return $node;
    }
    /**
     * @return array<string, list<Arg>>|null
     */
    private function findQueryStringProperties(Property $property, Class_ $class): ?array
    {
        if ($property->props === []) {
            return null;
        }
        $array = $property->props[0]->default;
        if (!$array instanceof Array_ || $array->items === []) {
            return null;
        }
        $properties = [];
        $toFilter = [];
        foreach ($array->items as $item) {
            if ($item === null) {
                continue;
            }
            if ($item->key instanceof String_ && $item->value instanceof Array_) {
                if (!$class->getProperty($item->key->value) instanceof Property) {
                    continue;
                }
                $args = $this->processArrayOptionsIntoArgs($item->value);
                if ($args === null) {
                    continue;
                }
                $properties[$item->key->value] = $args;
                $toFilter[] = $item;
                continue;
            }
            // the property can be in a trait or a parent class, where the attribute cannot be added
            if ($item->value instanceof String_ && $class->getProperty($item->value->value) instanceof Property) {
                $properties[$item->value->value] = [];
                $toFilter[] = $item;
            }
        }
        if ($properties === []) {
            return null;
        }
        // we remove the array properties which will be converted
        $array->items = array_filter($array->items, static fn(?ArrayItem $arrayItem): bool => !in_array($arrayItem, $toFilter, \true));
        return $properties;
    }
    /**
     * $queryString adds browser history entries by default, but #[Url] does not
     */
    private function createHistoryArg(): Arg
    {
        return new Arg($this->nodeFactory->createTrue(), \false, \false, [], new Identifier('history'));
    }
    /**
     * @param  list<Arg>  $args
     */
    private function addUrlAttributeToProperty(Property $property, array $args): void
    {
        if ($this->phpAttributeAnalyzer->hasPhpAttribute($property, self::URL_ATTRIBUTE)) {
            return;
        }
        $property->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified(self::URL_ATTRIBUTE), array_merge($args, [$this->createHistoryArg()]))]);
    }
    /**
     * @return list<Arg>|null
     */
    private function processArrayOptionsIntoArgs(Array_ $array): ?array
    {
        $args = [];
        foreach ($array->items as $item) {
            if ($item === null) {
                continue;
            }
            if ($item->key instanceof String_ && $item->value instanceof Scalar && in_array($item->key->value, ['except', 'as'], \true)) {
                $args[] = new Arg($item->value, \false, \false, [], new Identifier($item->key->value));
            }
        }
        if (count($args) !== count($array->items)) {
            return null;
        }
        return $args;
    }
    private function attemptQueryStringRemoval(Class_ $class, Property $property): void
    {
        $array = $property->props[0]->default;
        if ($array instanceof Array_ && $array->items === []) {
            $class->stmts = array_filter($class->stmts, static fn(Node $node): bool => $node !== $property);
        }
    }
}
