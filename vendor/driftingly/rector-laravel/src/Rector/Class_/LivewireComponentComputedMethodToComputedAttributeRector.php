<?php

namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeVisitor;
use PHPStan\Type\ObjectType;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\LivewireComponentComputedMethodToComputedAttributeRector\LivewireComponentComputedMethodToComputedAttributeRectorTest;
/**
 * @see LivewireComponentComputedMethodToComputedAttributeRectorTest
 */
final class LivewireComponentComputedMethodToComputedAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private PhpAttributeAnalyzer $phpAttributeAnalyzer;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var string
     */
    private const COMPUTED_ATTRIBUTE = 'RectorPrefix202612\Livewire\Attributes\Computed';
    /**
     * @var string
     */
    private const COMPONENT_CLASS = 'RectorPrefix202612\Livewire\Component';
    /**
     * @var string
     */
    private const METHOD_PATTERN = '/^get(?\'methodName\'[\w]*)Property$/';
    public function __construct(PhpAttributeAnalyzer $phpAttributeAnalyzer, BetterNodeFinder $betterNodeFinder)
    {
        $this->phpAttributeAnalyzer = $phpAttributeAnalyzer;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Converts the computed methods of a Livewire component to use the Computed Attribute', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Component;

class MyComponent extends Component
{
    public function getFooBarProperty()
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Component;

class MyComponent extends Component
{
    #[\Livewire\Attributes\Computed]
    public function fooBar()
    {
    }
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
        $renamedMethods = [];
        foreach ($node->stmts as $stmt) {
            if ($stmt instanceof ClassMethod && $stmt->isPublic() && (bool) preg_match(self::METHOD_PATTERN, $this->getName($stmt), $matches)) {
                $methodName = lcfirst($matches['methodName']);
                if ($this->methodExistsInClass($node, $methodName)) {
                    continue;
                }
                if ($this->phpAttributeAnalyzer->hasPhpAttribute($stmt, self::COMPUTED_ATTRIBUTE)) {
                    continue;
                }
                // the parent method might not be renamed
                if ($this->isParentMethodCalled($node, $matches[0])) {
                    continue;
                }
                $this->addComputedAttributeToClassMethodAndRename($stmt, $methodName);
                $renamedMethods[$matches[0]] = $methodName;
            }
        }
        if ($renamedMethods === []) {
            return null;
        }
        $this->renameLocalMethodCalls($node, $renamedMethods);
        return $node;
    }
    private function addComputedAttributeToClassMethodAndRename(ClassMethod $classMethod, string $name): void
    {
        $classMethod->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified(self::COMPUTED_ATTRIBUTE))]);
        $classMethod->name = new Identifier($name);
    }
    /**
     * @param  array<string, string>  $renamedMethods
     */
    private function renameLocalMethodCalls(Class_ $class, array $renamedMethods): void
    {
        $this->traverseNodesWithCallable($class->stmts, function (Node $node) use ($renamedMethods): ?int {
            // $this is a different object there
            if ($node instanceof Class_) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (!$node instanceof MethodCall || !$this->isName($node->var, 'this')) {
                return null;
            }
            $newName = $renamedMethods[$this->getName($node->name) ?? ''] ?? null;
            if ($newName !== null) {
                $node->name = new Identifier($newName);
            }
            return null;
        });
    }
    private function isParentMethodCalled(Class_ $class, string $methodName): bool
    {
        return $this->betterNodeFinder->findFirst($class->stmts, fn(Node $node): bool => $node instanceof StaticCall && $this->isName($node->class, 'parent') && $this->isName($node->name, $methodName)) instanceof StaticCall;
    }
    private function methodExistsInClass(Class_ $class, string $methodName): bool
    {
        return $this->getType($class)->hasMethod($methodName)->yes();
    }
}
