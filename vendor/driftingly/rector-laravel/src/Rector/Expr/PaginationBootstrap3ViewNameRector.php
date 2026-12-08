<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Expr;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Expr\PaginationBootstrap3ViewNameRector\PaginationBootstrap3ViewNameRectorTest;
/**
 * @changelog https://github.com/laravel/framework/pull/56307
 *
 * @see PaginationBootstrap3ViewNameRectorTest
 */
final class PaginationBootstrap3ViewNameRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var mixed[]
     */
    private const VIEW_NAMES = ['pagination::default' => 'pagination::bootstrap-3', 'pagination::simple-default' => 'pagination::simple-bootstrap-3'];
    /**
     * @var ObjectType[]
     * @readonly
     */
    private array $paginatorObjectTypes;
    public function __construct()
    {
        $this->paginatorObjectTypes = [new ObjectType('Illuminate\Contracts\Pagination\Paginator'), new ObjectType('Illuminate\Contracts\Pagination\CursorPaginator'), new ObjectType('Illuminate\Pagination\AbstractPaginator'), new ObjectType('Illuminate\Pagination\AbstractCursorPaginator')];
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=13.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename the "pagination::default" and "pagination::simple-default" views to their Bootstrap 3 names', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Pagination\Paginator;

Paginator::defaultView('pagination::default');
Paginator::defaultSimpleView('pagination::simple-default');

$paginator->links('pagination::default');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Pagination\Paginator;

Paginator::defaultView('pagination::bootstrap-3');
Paginator::defaultSimpleView('pagination::simple-bootstrap-3');

$paginator->links('pagination::bootstrap-3');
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
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->isFirstClassCallable()) {
            return null;
        }
        if (!$this->isPaginatorViewCall($node)) {
            return null;
        }
        $viewArg = $node->getArg('view', 0);
        if (!$viewArg instanceof Arg || !$viewArg->value instanceof String_) {
            return null;
        }
        $newViewName = self::VIEW_NAMES[$viewArg->value->value] ?? null;
        if ($newViewName === null) {
            return null;
        }
        $viewArg->value = new String_($newViewName);
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $node
     */
    private function isPaginatorViewCall($node): bool
    {
        if ($node instanceof StaticCall) {
            return $this->isNames($node->name, ['defaultView', 'defaultSimpleView']) && $this->isObjectType($node->class, new ObjectType('Illuminate\Pagination\AbstractPaginator'));
        }
        return $this->isNames($node->name, ['links', 'render']) && $this->nodeTypeResolver->isObjectTypes($node->var, $this->paginatorObjectTypes);
    }
}
