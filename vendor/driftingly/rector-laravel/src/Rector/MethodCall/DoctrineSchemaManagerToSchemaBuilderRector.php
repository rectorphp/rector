<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\DoctrineSchemaManagerToSchemaBuilderRector\DoctrineSchemaManagerToSchemaBuilderRectorTest;
/**
 * @see https://laravel.com/docs/11.x/upgrade#doctrine-dbal-removal
 * @see DoctrineSchemaManagerToSchemaBuilderRectorTest
 */
final class DoctrineSchemaManagerToSchemaBuilderRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace the removed getDoctrineSchemaManager() checks of tables, columns and indexes with the native schema builder', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Support\Facades\DB;

DB::getDoctrineSchemaManager()->tablesExist('users');
DB::getDoctrineSchemaManager()->listTableDetails('users')->hasIndex('users_email_index');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Support\Facades\DB;

DB::getSchemaBuilder()->hasTable('users');
DB::getSchemaBuilder()->hasIndex('users', 'users_email_index');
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
     * @param  MethodCall  $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if ($node->isFirstClassCallable()) {
            return null;
        }
        if ($this->isName($node->name, 'tablesExist')) {
            return $this->refactorTablesExist($node);
        }
        if ($this->isNames($node->name, ['hasIndex', 'hasColumn'])) {
            return $this->refactorTableDetails($node);
        }
        return null;
    }
    private function refactorTablesExist(MethodCall $methodCall): ?MethodCall
    {
        $table = $this->matchSingleArg($methodCall);
        // a list with one table
        if ($table instanceof Array_ && count($table->items) === 1 && !$table->items[0]->unpack) {
            $table = $table->items[0]->value;
        }
        if (!$table instanceof Expr || !$this->getType($table)->isString()->yes()) {
            return null;
        }
        return $this->createSchemaBuilderCall($methodCall->var, 'hasTable', [new Arg($table)]);
    }
    private function refactorTableDetails(MethodCall $methodCall): ?MethodCall
    {
        $tableCall = $methodCall->var;
        if (!$tableCall instanceof MethodCall || !$this->isNames($tableCall->name, ['listTableDetails', 'introspectTable'])) {
            return null;
        }
        $table = $this->matchSingleArg($tableCall);
        $name = $this->matchSingleArg($methodCall);
        if (!$table instanceof Expr || !$name instanceof Expr) {
            return null;
        }
        // Doctrine compares index names case-insensitively, Laravel only with lowercased ones
        if ($this->isName($methodCall->name, 'hasIndex') && $name instanceof String_ && strtolower($name->value) !== $name->value) {
            return null;
        }
        return $this->createSchemaBuilderCall($tableCall->var, (string) $this->getName($methodCall->name), [new Arg($table), new Arg($name)]);
    }
    private function matchSingleArg(MethodCall $methodCall): ?Expr
    {
        if ($methodCall->isFirstClassCallable()) {
            return null;
        }
        $args = $methodCall->getArgs();
        return count($args) === 1 && !$args[0]->unpack ? $args[0]->value : null;
    }
    /**
     * @param  Arg[]  $args
     */
    private function createSchemaBuilderCall(Expr $schemaManager, string $methodName, array $args): ?MethodCall
    {
        if (!$schemaManager instanceof MethodCall && !$schemaManager instanceof StaticCall) {
            return null;
        }
        if (!$this->isName($schemaManager->name, 'getDoctrineSchemaManager')) {
            return null;
        }
        $schemaManager->name = new Identifier('getSchemaBuilder');
        return new MethodCall($schemaManager, $methodName, $args);
    }
}
