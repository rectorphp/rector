<?php

namespace RectorLaravel\Rector\Class_;

use PhpParser\BuilderFactory;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Return_;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use PHPStan\Type\ObjectType;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\ModelCastsPropertyToCastsMethodRector\ModelCastsPropertyToCastsMethodRectorTest;
/**
 * @see https://github.com/laravel/framework/pull/47237
 * @see ModelCastsPropertyToCastsMethodRectorTest
 */
final class ModelCastsPropertyToCastsMethodRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    protected BuilderFactory $builderFactory;
    protected PhpDocInfoFactory $phpDocInfoFactory;
    protected DocBlockUpdater $docBlockUpdater;
    public function __construct(BuilderFactory $builderFactory, PhpDocInfoFactory $phpDocInfoFactory, DocBlockUpdater $docBlockUpdater)
    {
        $this->builderFactory = $builderFactory;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->docBlockUpdater = $docBlockUpdater;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Refactor Model $casts property with casts() method. Note: casts() is merged in the model constructor, so partial mocks that skip it, e.g. Mockery::mock(Model::class)->makePartial(), lose these casts and need to be updated manually', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

class Person extends Model
{
    protected $casts = [
        'age' => 'integer',
    ];
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

class Person extends Model
{
    protected function casts(): array
    {
        return [
            'age' => 'integer',
        ];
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
        // Check if it is a Model
        if (!$this->isObjectType($node, new ObjectType('Illuminate\Database\Eloquent\Model'))) {
            return null;
        }
        // Check if there is already a casts() method
        foreach ($node->stmts as $stmt) {
            if ($stmt instanceof ClassMethod && $this->isName($stmt, 'casts')) {
                return null;
            }
        }
        // Check if there is a protected $casts property
        foreach ($node->stmts as $index => $stmt) {
            if ($stmt instanceof Property && ($this->isName($stmt, 'casts') && $stmt->isProtected())) {
                $method = $this->builderFactory->method('casts')->setReturnType('array')->makeProtected();
                if ($stmt->getDocComment() instanceof Doc) {
                    $method->setDocComment($stmt->getDocComment());
                }
                unset($node->stmts[$index]);
                // convert the property to a return statement
                $method->addStmt(new Return_($stmt->props[0]->default));
                $methodNode = $method->getNode();
                $node->stmts[] = $methodNode;
                $node->stmts = array_values($node->stmts);
                $this->restorePhpDoc($methodNode);
                return $node;
            }
        }
        return null;
    }
    /**
     * @param \PhpParser\Node|\PhpParser\Node\Stmt\ClassMethod $methodNode
     */
    private function restorePhpDoc($methodNode): void
    {
        $phpDocInfo = $this->phpDocInfoFactory->createFromNodeOrEmpty($methodNode);
        $varTagValueNode = $phpDocInfo->getVarTagValueNode();
        if (!$varTagValueNode instanceof VarTagValueNode) {
            return;
        }
        $phpDocInfo->addTagValueNode(new ReturnTagValueNode($varTagValueNode->type, $varTagValueNode->description));
        $phpDocInfo->removeByType(VarTagValueNode::class);
        $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($methodNode);
    }
}
