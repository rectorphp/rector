<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\RawExpressionToStringInConnectionCallRector\RawExpressionToStringInConnectionCallRectorTest;
/**
 * @see https://laravel.com/docs/10.x/upgrade#database-expressions
 * @see RawExpressionToStringInConnectionCallRectorTest
 */
final class RawExpressionToStringInConnectionCallRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string[]
     */
    private const CONNECTION_METHODS = ['select', 'selectOne', 'selectFromWriteConnection', 'scalar', 'cursor', 'insert', 'update', 'delete', 'statement', 'affectingStatement', 'unprepared'];
    /**
     * @var string[]
     */
    private const CONNECTION_CLASSES = ['Illuminate\Database\ConnectionInterface', 'Illuminate\Database\Connection', 'Illuminate\Database\DatabaseManager'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=10.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Pass plain SQL string instead of DB::raw() to connection methods, as they accept only strings', [new CodeSample(<<<'CODE_SAMPLE'
DB::statement(DB::raw('PRAGMA foreign_keys = ON'));
CODE_SAMPLE
, <<<'CODE_SAMPLE'
DB::statement('PRAGMA foreign_keys = ON');
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, StaticCall::class];
    }
    /**
     * @param  MethodCall|StaticCall  $node
     * @return \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall|null
     */
    public function refactor(Node $node)
    {
        if ($node->isFirstClassCallable() || !$this->isNames($node->name, self::CONNECTION_METHODS)) {
            return null;
        }
        $queryArg = $node->getArgs()[0] ?? null;
        if (!$queryArg instanceof Arg || !$this->isConnection($node)) {
            return null;
        }
        $rawCall = $queryArg->value;
        if (!$rawCall instanceof MethodCall && !$rawCall instanceof StaticCall) {
            return null;
        }
        if ($rawCall->isFirstClassCallable() || !$this->isName($rawCall->name, 'raw') || !$this->isConnection($rawCall)) {
            return null;
        }
        $rawArgs = $rawCall->getArgs();
        if (count($rawArgs) !== 1 || $rawArgs[0]->unpack) {
            return null;
        }
        $queryArg->value = $rawArgs[0]->value;
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function isConnection($call): bool
    {
        if ($call instanceof StaticCall) {
            return $this->isName($call->class, 'Illuminate\Support\Facades\DB');
        }
        $found = \false;
        foreach (self::CONNECTION_CLASSES as $connectionClass) {
            if ($this->isObjectType($call->var, new ObjectType($connectionClass))) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
