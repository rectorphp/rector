<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\MissingContractMethodAnalyzer;
use RectorLaravel\Tests\Rector\Class_\AddTouchMethodToCacheStoreRector\AddTouchMethodToCacheStoreRectorTest;
/**
 * @see https://laravel.com/docs/13.x/upgrade#store-and-repository-contracts-touch
 * @see AddTouchMethodToCacheStoreRectorTest
 */
final class AddTouchMethodToCacheStoreRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private MissingContractMethodAnalyzer $missingContractMethodAnalyzer;
    public function __construct(MissingContractMethodAnalyzer $missingContractMethodAnalyzer)
    {
        $this->missingContractMethodAnalyzer = $missingContractMethodAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=13.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add the touch() method required by the cache Store contract to custom cache stores', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Contracts\Cache\Store;

class CustomStore implements Store
{
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Contracts\Cache\Store;

class CustomStore implements Store
{
    public function touch($key, $seconds): bool
    {
        $value = $this->get($key);

        return $value !== null && $this->put($key, $value, $seconds);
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
        if (!$this->missingContractMethodAnalyzer->isMissing($node, 'Illuminate\Contracts\Cache\Store', 'touch')) {
            return null;
        }
        $keyVariable = new Variable('key');
        $secondsVariable = new Variable('seconds');
        $valueVariable = new Variable('value');
        $thisVariable = new Variable('this');
        $getCall = new MethodCall($thisVariable, 'get', [new Arg($keyVariable)]);
        $putCall = new MethodCall($thisVariable, 'put', [new Arg($keyVariable), new Arg($valueVariable), new Arg($secondsVariable)]);
        $node->stmts[] = new ClassMethod('touch', ['flags' => Modifiers::PUBLIC, 'params' => [new Param($keyVariable), new Param($secondsVariable)], 'returnType' => new Identifier('bool'), 'stmts' => [new Expression(new Assign($valueVariable, $getCall)), new Return_(new BooleanAnd(new NotIdentical($valueVariable, new ConstFetch(new Name('null'))), $putCall))]]);
        return $node;
    }
}
