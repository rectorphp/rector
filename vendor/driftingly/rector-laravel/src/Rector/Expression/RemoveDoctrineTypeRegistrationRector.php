<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeVisitor;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Expression\RemoveDoctrineTypeRegistrationRector\RemoveDoctrineTypeRegistrationRectorTest;
/**
 * @see https://laravel.com/docs/11.x/upgrade#doctrine-dbal-removal
 * @see RemoveDoctrineTypeRegistrationRectorTest
 */
final class RemoveDoctrineTypeRegistrationRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove the registration of Doctrine types, as Laravel no longer uses Doctrine to read the database schema', [new CodeSample(<<<'CODE_SAMPLE'
DB::getDoctrineSchemaManager()->getDatabasePlatform()->registerDoctrineTypeMapping('enum', 'string');

Schema::table('users', function () {
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
Schema::table('users', function () {
});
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
     * @param  Expression  $node
     * @return NodeVisitor::REMOVE_NODE|null
     */
    public function refactor(Node $node): ?int
    {
        $call = $node->expr;
        if ($call instanceof StaticCall) {
            return $this->isName($call->name, 'registerDoctrineType') && $this->isName($call->class, 'Illuminate\Support\Facades\DB') ? NodeVisitor::REMOVE_NODE : null;
        }
        if (!$call instanceof MethodCall || !$this->isNames($call->name, ['registerDoctrineTypeMapping', 'markDoctrineTypeCommented'])) {
            return null;
        }
        $caller = $call->var;
        while ($caller instanceof MethodCall || $caller instanceof StaticCall) {
            if ($this->isNames($caller->name, ['getDoctrineSchemaManager', 'getDoctrineConnection'])) {
                return NodeVisitor::REMOVE_NODE;
            }
            if ($caller instanceof StaticCall) {
                return null;
            }
            $caller = $caller->var;
        }
        return null;
    }
}
