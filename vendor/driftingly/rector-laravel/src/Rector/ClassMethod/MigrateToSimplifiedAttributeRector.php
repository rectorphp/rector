<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\ClassMethod;

use PhpParser\Comment\Doc;
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitor;
use PHPStan\PhpDocParser\Ast\PhpDoc\ParamTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use PHPStan\Type\ObjectType;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\ClassMethod\MigrateToSimplifiedAttributeRector\MigrateToSimplifiedAttributeRectorTest;
/** @see MigrateToSimplifiedAttributeRectorTest */
final class MigrateToSimplifiedAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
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
    public function __construct(BetterNodeFinder $betterNodeFinder, PhpDocInfoFactory $phpDocInfoFactory, DocBlockUpdater $docBlockUpdater)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->docBlockUpdater = $docBlockUpdater;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=9.0');
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }
    /**
     * @param  Class_  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isObjectType($node, new ObjectType('Illuminate\Database\Eloquent\Model'))) {
            return null;
        }
        $classMethods = $node->getMethods();
        $hasChanged = \false;
        foreach ($node->stmts as $key => $stmt) {
            if (!$stmt instanceof ClassMethod || $stmt->isAbstract()) {
                continue;
            }
            $newNode = $this->refactorClassMethod($stmt, $classMethods);
            if ($newNode === null) {
                continue;
            }
            if ($newNode instanceof ClassMethod) {
                $node->stmts[$key] = $newNode;
                $hasChanged = \true;
            } elseif ($newNode === NodeVisitor::REMOVE_NODE) {
                unset($node->stmts[$key]);
                $hasChanged = \true;
            }
        }
        if ($hasChanged) {
            $node->stmts = array_values($node->stmts);
            return $node;
        }
        return null;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Migrate to the new Model attributes syntax', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    public function getFirstNameAttribute($value)
    {
        return ucfirst($value);
    }

    public function setFirstNameAttribute($value)
    {
        $this->attributes['first_name'] = strtolower($value);
        $this->attributes['first_name_upper'] = strtoupper($value);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    protected function firstName(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: function ($value) {
            return ucfirst($value);
        }, set: function ($value) {
            return ['first_name' => strtolower($value), 'first_name_upper' => strtoupper($value)];
        });
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @param  ClassMethod[]  $allClassMethods
     * @return int|\PhpParser\Node\Stmt\ClassMethod|null
     */
    private function refactorClassMethod(ClassMethod $classMethod, array $allClassMethods)
    {
        $nodeName = $classMethod->name->name;
        if (!$this->isAccessor($nodeName) && !$this->isMutator($nodeName)) {
            return null;
        }
        $attributeName = $this->parseAttributeName($nodeName);
        if ($attributeName === '') {
            return null;
        }
        // Skip if the new attribute name is already used
        foreach ($allClassMethods as $allClassMethod) {
            if ($this->isName($allClassMethod, $attributeName)) {
                return null;
            }
        }
        if ($this->isAccessor($nodeName)) {
            $mutator = $this->findPossibleMutator($allClassMethods, $attributeName);
            $accessor = $classMethod;
        } else {
            $accessor = $this->findPossibleAccessor($allClassMethods, $attributeName);
            $mutator = $classMethod;
        }
        if ($this->hasMultipleParams($accessor) || $this->hasMultipleParams($mutator)) {
            return null;
        }
        if ($mutator instanceof ClassMethod && !$this->canMigrateMutator($mutator)) {
            return null;
        }
        // This means we have both an accessor and a mutator
        // So we generate the new method where the accessor
        // is placed on the model and remove the mutator,
        // so we don't run the refactoring twice
        if ($accessor instanceof ClassMethod && $mutator instanceof ClassMethod && $this->isMutator($nodeName)) {
            return NodeVisitor::REMOVE_NODE;
        }
        if ($accessor instanceof ClassMethod && $mutator instanceof ClassMethod) {
            $newNode = $this->createAccessorAndMutator($accessor, $mutator, $attributeName);
        } elseif ($accessor instanceof ClassMethod) {
            $newNode = $this->createAccessor($attributeName, $classMethod);
        } else {
            $newNode = $this->createMutator($attributeName, $classMethod);
        }
        // Preserve docblock, without @param and @return tags that no longer match
        $docComment = $classMethod->getDocComment();
        if ($docComment instanceof Doc) {
            $newNode->setDocComment($docComment);
            $phpDocInfo = $this->phpDocInfoFactory->createFromNodeOrEmpty($newNode);
            $hasParamTags = $phpDocInfo->removeByType(ParamTagValueNode::class);
            $hasReturnTags = $phpDocInfo->removeByType(ReturnTagValueNode::class);
            if ($hasParamTags || $hasReturnTags) {
                $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($newNode);
            }
        }
        return $newNode;
    }
    private function createAccessor(string $attributeName, ClassMethod $classMethod): ClassMethod
    {
        return $this->createAttributeClassMethod($attributeName, $classMethod, $classMethod->stmts, 'get');
    }
    private function createMutator(string $attributeName, ClassMethod $classMethod): ClassMethod
    {
        $statements = $this->getMutatorStatements($classMethod);
        return $this->createAttributeClassMethod($attributeName, $classMethod, $statements, 'set');
    }
    private function createAccessorAndMutator(ClassMethod $accessor, ClassMethod $mutator, string $attributeName): ClassMethod
    {
        return new ClassMethod(new Identifier($attributeName), ['attrGroups' => [], 'flags' => Modifiers::PROTECTED, 'params' => [], 'returnType' => new FullyQualified('Illuminate\Database\Eloquent\Casts\Attribute'), 'stmts' => [new Return_(new StaticCall(new FullyQualified('Illuminate\Database\Eloquent\Casts\Attribute'), new Identifier('make'), [new Arg(new Closure(['params' => $accessor->params, 'stmts' => $accessor->stmts ?? [], 'returnType' => $accessor->returnType]), \false, \false, [], new Identifier('get')), new Arg(new Closure(['params' => $mutator->params, 'stmts' => $this->getMutatorStatements($mutator)]), \false, \false, [], new Identifier('set'))]))]]);
    }
    /**
     * @param  array<Stmt>|null  $statements
     */
    private function createAttributeClassMethod(string $attributeName, ClassMethod $classMethod, ?array $statements, string $identifierName): ClassMethod
    {
        return new ClassMethod(new Identifier($attributeName), ['attrGroups' => $classMethod->attrGroups, 'flags' => Modifiers::PROTECTED, 'params' => [], 'returnType' => new FullyQualified('Illuminate\Database\Eloquent\Casts\Attribute'), 'stmts' => [new Return_(new StaticCall(new FullyQualified('Illuminate\Database\Eloquent\Casts\Attribute'), new Identifier('make'), [new Arg(new Closure(['params' => $classMethod->params, 'stmts' => $statements ?? [], 'returnType' => $identifierName === 'get' ? $classMethod->returnType : null]), \false, \false, [], new Identifier($identifierName))]))]]);
    }
    private function isAccessor(string $nodeName): bool
    {
        return strncmp($nodeName, 'get', strlen('get')) === 0 && substr_compare($nodeName, 'Attribute', -strlen('Attribute')) === 0;
    }
    private function isMutator(string $nodeName): bool
    {
        return strncmp($nodeName, 'set', strlen('set')) === 0 && substr_compare($nodeName, 'Attribute', -strlen('Attribute')) === 0;
    }
    /**
     * @param  ClassMethod[]  $allClassMethods
     */
    private function findPossibleAccessor(array $allClassMethods, string $attributeName): ?ClassMethod
    {
        foreach ($allClassMethods as $allClassMethod) {
            if ($allClassMethod->name->toString() === 'get' . ucfirst($attributeName) . 'Attribute') {
                return $allClassMethod;
            }
        }
        return null;
    }
    /**
     * @param  ClassMethod[]  $allClassMethods
     */
    private function findPossibleMutator(array $allClassMethods, string $attributeName): ?ClassMethod
    {
        foreach ($allClassMethods as $allClassMethod) {
            if ($allClassMethod->name->toString() === 'set' . ucfirst($attributeName) . 'Attribute') {
                return $allClassMethod;
            }
        }
        return null;
    }
    /**
     * Eloquent only passes the value to these methods, so extra parameters mean the method is also called directly.
     * An Attribute closure would receive the attributes array as its second argument.
     */
    private function hasMultipleParams(?ClassMethod $classMethod): bool
    {
        if (!$classMethod instanceof ClassMethod || $classMethod->params === []) {
            return \false;
        }
        return count($classMethod->params) > 1 || $classMethod->params[0]->variadic;
    }
    /**
     * Only top-level attribute assignments can be turned into returned array items
     */
    private function canMigrateMutator(ClassMethod $classMethod): bool
    {
        $stmts = $classMethod->stmts ?? [];
        if ($this->betterNodeFinder->hasInstancesOfInFunctionLikeScoped($classMethod, Return_::class)) {
            return \false;
        }
        $topLevelAssigns = [];
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Expression && $stmt->expr instanceof Assign) {
                $topLevelAssigns[] = $stmt->expr;
            }
        }
        /** @var Assign[] $assigns */
        $assigns = $this->betterNodeFinder->findInstancesOf($stmts, [Assign::class]);
        foreach ($assigns as $assign) {
            if ($this->isAttributesAssignment($assign) && !in_array($assign, $topLevelAssigns, \true)) {
                return \false;
            }
        }
        return \true;
    }
    /**
     * @return Stmt[]
     */
    private function getMutatorStatements(ClassMethod $classMethod): array
    {
        $assignments = $this->betterNodeFinder->findInstancesOf($classMethod->stmts ?? [], [Assign::class]);
        // Get all statements that are assignments to attributes
        // updated for the new syntax
        $attributesAssignmentStatements = [];
        /** @var Assign $assignment */
        foreach ($assignments as $assignment) {
            if (!$this->isAttributesAssignment($assignment)) {
                continue;
            }
            /** @var ArrayDimFetch $assignmentVar */
            $assignmentVar = $assignment->var;
            $attributesAssignmentStatements[] = new ArrayItem($assignment->expr, $assignmentVar->dim);
        }
        // Get all statements that are not assignments to attributes
        $statements = array_filter($classMethod->stmts ?? [], function (Stmt $stmt): bool {
            if (!$stmt instanceof Expression) {
                return \true;
            }
            if (!$stmt->expr instanceof Assign) {
                return \true;
            }
            return !$this->isAttributesAssignment($stmt->expr);
        });
        // Append the updated attributes assignment statements
        $statements[] = new Return_(new Array_($attributesAssignmentStatements));
        return $statements;
    }
    private function isAttributesAssignment(Assign $assign): bool
    {
        $arrayDimFetch = $assign->var;
        if (!$arrayDimFetch instanceof ArrayDimFetch) {
            return \false;
        }
        $propertyFetch = $arrayDimFetch->var;
        if (!$propertyFetch instanceof PropertyFetch) {
            return \false;
        }
        if (!$this->isName($propertyFetch, 'attributes')) {
            return \false;
        }
        return $this->isName($propertyFetch->var, 'this');
    }
    private function parseAttributeName(string $nodeName): string
    {
        $attributeName = (string) substr($nodeName, 3);
        $attributeName = (string) substr($attributeName, 0, -strlen('Attribute'));
        return lcfirst($attributeName);
    }
}
