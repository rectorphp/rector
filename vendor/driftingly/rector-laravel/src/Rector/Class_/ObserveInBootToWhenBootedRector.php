<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeVisitor;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\ObserveInBootToWhenBootedRector\ObserveInBootToWhenBootedRectorTest;
/**
 * @see https://laravel.com/docs/13.x/upgrade#model-booting-and-nested-instantiation
 * @see ObserveInBootToWhenBootedRectorTest
 */
final class ObserveInBootToWhenBootedRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=13.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Move observe() from the boot() method of a model to the whenBooted() callback, as a model can no longer be created while it boots', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected static function boot()
    {
        parent::boot();

        static::observe(TicketObserver::class);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected static function boot()
    {
        parent::boot();

        static::whenBooted(fn () => static::observe(TicketObserver::class));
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
     * @param  Class_  $node
     */
    public function refactor(Node $node): ?Class_
    {
        $bootClassMethod = $node->getMethod('boot');
        if (!$bootClassMethod instanceof ClassMethod || !$bootClassMethod->isStatic()) {
            return null;
        }
        if (!$this->isObjectType($node, new ObjectType('Illuminate\Database\Eloquent\Model'))) {
            return null;
        }
        $hasChanged = \false;
        $this->traverseNodesWithCallable((array) $bootClassMethod->stmts, function (Node $subNode) use (&$hasChanged) {
            // callbacks run later, or are already wrapped
            if ($subNode instanceof FunctionLike || $subNode instanceof Class_) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (!$subNode instanceof Expression || !$this->isObserveCall($subNode->expr)) {
                return null;
            }
            /** @var StaticCall $observeCall */
            $observeCall = $subNode->expr;
            $subNode->expr = new StaticCall($observeCall->class, 'whenBooted', [new Arg(new ArrowFunction(['expr' => $observeCall]))]);
            $hasChanged = \true;
            return $subNode;
        });
        return $hasChanged ? $node : null;
    }
    private function isObserveCall(Expr $expr): bool
    {
        return $expr instanceof StaticCall && !$expr->isFirstClassCallable() && $this->isName($expr->name, 'observe') && $this->isNames($expr->class, ['static', 'self']);
    }
}
