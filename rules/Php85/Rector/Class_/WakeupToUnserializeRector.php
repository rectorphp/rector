<?php

declare (strict_types=1);
namespace Rector\Php85\Rector\Class_;

use PhpParser\Node\Stmt\Return_;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see https://3v4l.org/NS419
 * @see https://3v4l.org/nMOpl
 * @see https://wiki.php.net/rfc/deprecations_php_8_5#deprecate_the_sleep_and_wakeup_magic_methods
 * @see \Rector\Tests\Php85\Rector\Class_\WakeupToUnserializeRector\WakeupToUnserializeRectorTest
 */
final class WakeupToUnserializeRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_85;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change __wakeup() to __unserialize()', [new CodeSample(<<<'CODE_SAMPLE'
class User {
    private $connection;

    public function __wakeup() {
        $this->connection = connect();
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class User {
    private $connection;

    public function __unserialize(array $data): void{
        foreach ($data as $property => $value) {
            $property = array_last(explode("\x00", $property));
            if (property_exists($this, $property)) {
                $this->{$property} = $value;
            }
        }
        $this->connection = connect();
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
    public function refactor(Node $node): ?Node
    {
        if ($node->getMethod('__unserialize') instanceof ClassMethod) {
            return null;
        }
        $classMethod = $node->getMethod('__wakeup');
        if (!$classMethod instanceof ClassMethod || $classMethod->stmts === null) {
            return null;
        }
        if ($this->shouldSkip($classMethod)) {
            return null;
        }
        $classMethod->name = new Identifier('__unserialize');
        $classMethod->returnType = new Identifier('void');
        $param = new Param(new Variable('data'), null, new Identifier('array'));
        $classMethod->params[] = $param;
        $classMethod->stmts = array_merge([$this->assignProperties()], $classMethod->stmts);
        return $node;
    }
    private function shouldSkip(ClassMethod $classMethod): bool
    {
        // the parent __wakeup() has to be changed together with its calls
        $hasWakeupCall = (bool) $this->betterNodeFinder->findFirst((array) $classMethod->stmts, fn(Node $node): bool => $node instanceof StaticCall && $this->isName($node->name, '__wakeup'));
        if ($hasWakeupCall) {
            return \true;
        }
        $found = \false;
        foreach ($this->betterNodeFinder->findReturnsScoped($classMethod) as $return) {
            if ($return->expr instanceof Expr) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function assignProperties(): Foreach_
    {
        // private and protected properties are named "\0ClassName\0property" and "\0*\0property" in $data
        $explodeFuncCall = new FuncCall(new Name('explode'), [new Arg(new String_("\x00", [AttributeKey::KIND => String_::KIND_DOUBLE_QUOTED])), new Arg(new Variable('property'))]);
        $propertyNameAssign = new Assign(new Variable('property'), new FuncCall(new Name('array_last'), [new Arg($explodeFuncCall)]));
        $assign = new Assign(new PropertyFetch(new Variable('this'), new Variable('property')), new Variable('value'));
        $if = new If_(new FuncCall(new Name('property_exists'), [new Arg(new Variable('this')), new Arg(new Variable('property'))]), ['stmts' => [new Expression($assign)]]);
        return new Foreach_(new Variable('data'), new Variable('value'), ['keyVar' => new Variable('property'), 'stmts' => [new Expression($propertyNameAssign), $if]]);
    }
}
