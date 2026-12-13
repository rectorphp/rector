<?php

declare (strict_types=1);
namespace Rector\Doctrine\Dbal213\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeVisitor;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Doctrine\Tests\Dbal213\Rector\MethodCall\StatementExecuteToExecuteQueryOrExecuteStatementRector\StatementExecuteToExecuteQueryOrExecuteStatementRectorTest
 *
 * @changelog https://github.com/doctrine/dbal/pull/4580
 */
final class StatementExecuteToExecuteQueryOrExecuteStatementRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string[]
     */
    private const STATEMENT_KEYWORDS = ['INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'MERGE', 'CREATE', 'ALTER', 'DROP', 'TRUNCATE', 'RENAME', 'GRANT', 'REVOKE', 'SET'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/dbal', '>=2.13.1 <6.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace Statement::execute() with executeStatement() for prepared data-changing SQL with unused result, executeQuery() otherwise', [new CodeSample(<<<'CODE_SAMPLE'
$statement = $connection->prepare('UPDATE user SET name = ?');
$statement->execute();

$statement = $connection->prepare('SELECT * FROM user');
$result = $statement->execute();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$statement = $connection->prepare('UPDATE user SET name = ?');
$statement->executeStatement();

$statement = $connection->prepare('SELECT * FROM user');
$result = $statement->executeQuery();
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ClassMethod::class, Function_::class, Closure::class];
    }
    /**
     * @param ClassMethod|Function_|Closure $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->stmts === null) {
            return null;
        }
        $preparedSqlByVariable = $this->resolvePreparedSqlByVariable($node);
        $hasChanged = \false;
        $this->traverseNodesWithCallable($node->stmts, function (Node $subNode) use ($preparedSqlByVariable, &$hasChanged): ?int {
            // nested functions are handled on their own
            if ($subNode instanceof ClassMethod || $subNode instanceof Function_ || $subNode instanceof Closure) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }
            // result is not used, so int from executeStatement() is safe
            if ($subNode instanceof Expression && $subNode->expr instanceof MethodCall) {
                if ($this->refactorExecuteCall($subNode->expr, $preparedSqlByVariable, \true)) {
                    $hasChanged = \true;
                }
                return null;
            }
            if ($subNode instanceof MethodCall && $this->refactorExecuteCall($subNode, $preparedSqlByVariable, \false)) {
                $hasChanged = \true;
            }
            return null;
        });
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
    /**
     * @param array<string, string|null> $preparedSqlByVariable
     */
    private function refactorExecuteCall(MethodCall $methodCall, array $preparedSqlByVariable, bool $isResultUnused): bool
    {
        if (!$this->isName($methodCall->name, 'execute')) {
            return \false;
        }
        if (!$this->isObjectType($methodCall->var, new ObjectType('Doctrine\DBAL\Statement'))) {
            return \false;
        }
        $sql = $this->resolvePreparedSql($methodCall->var, $preparedSqlByVariable);
        $methodCall->name = new Identifier($isResultUnused && $sql !== null && $this->isStatementSql($sql) ? 'executeStatement' : 'executeQuery');
        return \true;
    }
    /**
     * Variables assigned more than once map to null, as the SQL depends on control flow
     *
     * @return array<string, string|null>
     * @param \PhpParser\Node\Expr\Closure|\PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Function_ $node
     */
    private function resolvePreparedSqlByVariable($node): array
    {
        $preparedSqlByVariable = [];
        $this->traverseNodesWithCallable((array) $node->stmts, function (Node $subNode) use (&$preparedSqlByVariable): ?int {
            if ($subNode instanceof ClassMethod || $subNode instanceof Function_ || $subNode instanceof Closure) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }
            if (!$subNode instanceof Assign || !$subNode->var instanceof Variable) {
                return null;
            }
            $variableName = $this->getName($subNode->var);
            if ($variableName === null) {
                return null;
            }
            $preparedSqlByVariable[$variableName] = array_key_exists($variableName, $preparedSqlByVariable) ? null : $this->resolvePrepareCallSql($subNode->expr);
            return null;
        });
        return $preparedSqlByVariable;
    }
    /**
     * @param array<string, string|null> $preparedSqlByVariable
     */
    private function resolvePreparedSql(Expr $expr, array $preparedSqlByVariable): ?string
    {
        if ($expr instanceof Variable) {
            $variableName = $this->getName($expr);
            if ($variableName === null) {
                return null;
            }
            return $preparedSqlByVariable[$variableName] ?? null;
        }
        return $this->resolvePrepareCallSql($expr);
    }
    private function resolvePrepareCallSql(Expr $expr): ?string
    {
        if (!$expr instanceof MethodCall || !$this->isName($expr->name, 'prepare')) {
            return null;
        }
        if ($expr->isPartialFunctionApplication() || $expr->getRawArgs() === []) {
            return null;
        }
        $sqlExpr = $expr->getArgs()[0]->value;
        if (!$sqlExpr instanceof String_) {
            return null;
        }
        return $sqlExpr->value;
    }
    private function isStatementSql(string $sql): bool
    {
        if (preg_match('#^\s*\(*\s*(\w+)#', $sql, $match) !== 1) {
            return \false;
        }
        return in_array(strtoupper($match[1]), self::STATEMENT_KEYWORDS, \true);
    }
}
