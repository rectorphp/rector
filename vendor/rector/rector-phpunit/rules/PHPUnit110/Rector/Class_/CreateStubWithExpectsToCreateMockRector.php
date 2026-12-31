<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit110\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\UnionType;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IntersectionTypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\Enum\PHPUnitClassName;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * Expectations on a stub are deprecated since PHPUnit 11.0, a stub has no expects() method since PHPUnit 12.0
 *
 * @see \Rector\PHPUnit\Tests\PHPUnit110\Rector\Class_\CreateStubWithExpectsToCreateMockRector\CreateStubWithExpectsToCreateMockRectorTest
 */
final class CreateStubWithExpectsToCreateMockRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
    /**
     * @readonly
     */
    private DocBlockUpdater $docBlockUpdater;
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer, BetterNodeFinder $betterNodeFinder, PhpDocInfoFactory $phpDocInfoFactory, DocBlockUpdater $docBlockUpdater)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->docBlockUpdater = $docBlockUpdater;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change createStub() to createMock(), when the expects() method is called on the created object', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test()
    {
        $someStub = $this->createStub(SomeClass::class);
        $someStub->expects($this->once())
            ->method('someMethod');
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test()
    {
        $someStub = $this->createMock(SomeClass::class);
        $someStub->expects($this->once())
            ->method('someMethod');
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
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Class_
    {
        if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        $hasChanged = \false;
        $assigns = [];
        $methodCalls = [];
        foreach ($node->getMethods() as $classMethod) {
            // createMock() is not static
            if ($classMethod->isStatic()) {
                continue;
            }
            $methodAssigns = $this->findAssigns($classMethod);
            $methodMethodCalls = $this->findMethodCalls($classMethod);
            foreach ($this->matchCreateStubCalls($methodAssigns, $methodMethodCalls, \false) as $createStubCall) {
                $createStubCall->name = new Identifier('createMock');
                $hasChanged = \true;
            }
            $assigns = array_merge($assigns, $methodAssigns);
            $methodCalls = array_merge($methodCalls, $methodMethodCalls);
        }
        foreach ($this->matchCreateStubCalls($assigns, $methodCalls, \true) as $propertyName => $createStubCall) {
            $createStubCall->name = new Identifier('createMock');
            $hasChanged = \true;
            $property = $node->getProperty((string) $propertyName);
            if ($property instanceof Property) {
                $this->refactorProperty($property);
            }
        }
        return $hasChanged ? $node : null;
    }
    /**
     * @return Assign[]
     */
    private function findAssigns(ClassMethod $classMethod): array
    {
        return $this->betterNodeFinder->findInstancesOfScoped((array) $classMethod->stmts, Assign::class);
    }
    /**
     * @return MethodCall[]
     */
    private function findMethodCalls(ClassMethod $classMethod): array
    {
        return $this->betterNodeFinder->findInstancesOfScoped((array) $classMethod->stmts, MethodCall::class);
    }
    /**
     * Variables or properties assigned exactly once, with a stub, that expects() is called on
     *
     * @param Assign[] $assigns
     * @param MethodCall[] $methodCalls
     * @return array<string, MethodCall|StaticCall>
     */
    private function matchCreateStubCalls(array $assigns, array $methodCalls, bool $isProperty): array
    {
        $assignedExprsByName = [];
        foreach ($assigns as $assign) {
            $name = $this->matchName($assign->var, $isProperty);
            if ($name !== null) {
                $assignedExprsByName[$name][] = $assign->expr;
            }
        }
        $createStubCalls = [];
        foreach ($methodCalls as $methodCall) {
            if (!$this->isName($methodCall->name, 'expects')) {
                continue;
            }
            $name = $this->matchName($methodCall->var, $isProperty);
            if ($name === null) {
                continue;
            }
            $assignedExprs = $assignedExprsByName[$name] ?? [];
            if (count($assignedExprs) !== 1) {
                continue;
            }
            $assignedExpr = $assignedExprs[0];
            if (!$assignedExpr instanceof MethodCall && !$assignedExpr instanceof StaticCall) {
                continue;
            }
            if (!$this->testsNodeAnalyzer->isPHPUnitMethodCallNames($assignedExpr, ['createStub'])) {
                continue;
            }
            $createStubCalls[$name] = $assignedExpr;
        }
        return $createStubCalls;
    }
    private function matchName(Expr $expr, bool $isProperty): ?string
    {
        if (!$isProperty) {
            return $expr instanceof Variable ? $this->getName($expr) : null;
        }
        if (!$expr instanceof PropertyFetch || !$this->isName($expr->var, 'this')) {
            return null;
        }
        return $this->getName($expr->name);
    }
    private function refactorProperty(Property $property): void
    {
        $this->refactorPropertyType($property);
        $phpDocInfo = $this->phpDocInfoFactory->createFromNode($property);
        $varTagValueNode = ($nullsafeVariable1 = $phpDocInfo) ? $nullsafeVariable1->getVarTagValueNode() : null;
        if ($varTagValueNode instanceof VarTagValueNode && $this->replaceStubInVarTag($varTagValueNode)) {
            $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($property);
        }
    }
    private function refactorPropertyType(Property $property): void
    {
        $type = $property->type;
        if ($this->isStubName($type)) {
            $property->type = new FullyQualified(PHPUnitClassName::MOCK_OBJECT);
        } elseif ($type instanceof NullableType && $this->isStubName($type->type)) {
            $type->type = new FullyQualified(PHPUnitClassName::MOCK_OBJECT);
        } elseif ($type instanceof UnionType || $type instanceof IntersectionType) {
            foreach ($type->types as $key => $innerType) {
                if ($this->isStubName($innerType)) {
                    $type->types[$key] = new FullyQualified(PHPUnitClassName::MOCK_OBJECT);
                }
            }
        }
    }
    private function isStubName(?Node $node): bool
    {
        return $node instanceof Name && $this->isName($node, PHPUnitClassName::STUB);
    }
    private function replaceStubInVarTag(VarTagValueNode $varTagValueNode): bool
    {
        $typeNode = $varTagValueNode->type;
        // fresh nodes (without original token positions) are re-printed, mutating in place is not
        if ($typeNode instanceof UnionTypeNode || $typeNode instanceof IntersectionTypeNode) {
            $hasChanged = \false;
            foreach ($typeNode->types as $key => $innerType) {
                if ($innerType instanceof IdentifierTypeNode && $this->isStubIdentifier($innerType)) {
                    $typeNode->types[$key] = new IdentifierTypeNode('\\' . PHPUnitClassName::MOCK_OBJECT);
                    $hasChanged = \true;
                }
            }
            return $hasChanged;
        }
        if ($typeNode instanceof IdentifierTypeNode && $this->isStubIdentifier($typeNode)) {
            $varTagValueNode->type = new IdentifierTypeNode('\\' . PHPUnitClassName::MOCK_OBJECT);
            return \true;
        }
        return \false;
    }
    private function isStubIdentifier(IdentifierTypeNode $identifierTypeNode): bool
    {
        return in_array(ltrim($identifierTypeNode->name, '\\'), ['Stub', PHPUnitClassName::STUB], \true);
    }
}
