<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ErrorSuppress;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\VariadicPlaceholder;
use PhpParser\NodeVisitor;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\FuncCall\UnlinkFuncCallToFileFacadeDeleteRector\UnlinkFuncCallToFileFacadeDeleteRectorTest;
/**
 * @changelog https://laravel.com/docs/filesystem
 *
 * @see UnlinkFuncCallToFileFacadeDeleteRectorTest
 */
final class UnlinkFuncCallToFileFacadeDeleteRector extends AbstractRector
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @var mixed[]
     */
    private const PEST_FUNCTIONS = ['it', 'test', 'describe', 'beforeEach', 'afterEach', 'beforeAll', 'afterAll', 'uses', 'pest', 'dataset'];
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use the File facade instead of the unlink() function.', [new CodeSample(<<<'CODE_SAMPLE'
unlink($path);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
\Illuminate\Support\Facades\File::delete($path);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ErrorSuppress::class, FuncCall::class];
    }
    /**
     * @param  ErrorSuppress|FuncCall  $node
     */
    public function refactor(Node $node): ?StaticCall
    {
        // File::delete() suppresses the failure itself, so the suppressor is dropped
        $funcCall = $node instanceof ErrorSuppress ? $node->expr : $node;
        if (!$funcCall instanceof FuncCall) {
            return null;
        }
        if (!$this->isName($funcCall, 'unlink')) {
            return null;
        }
        // tests often run without a booted app, so the facade root is missing there
        if ($this->testsNodeAnalyzer->isInTestClass($node) || $this->isPestFile()) {
            return null;
        }
        if ($funcCall->isFirstClassCallable()) {
            return $this->createFileDeleteCall([new VariadicPlaceholder()]);
        }
        // the stream context argument has no equivalent on the facade
        if (count($funcCall->args) !== 1) {
            return null;
        }
        $arg = $funcCall->getArg('filename', 0);
        if (!$arg instanceof Arg) {
            return null;
        }
        // the facade parameter is named $paths, so a filename: argument is passed positionally
        return $this->createFileDeleteCall([new Arg($arg->value)]);
    }
    private function isPestFile(): bool
    {
        $found = \false;
        $this->traverseNodesWithCallable($this->getFile()->getNewStmts(), function (Node $node) use (&$found): ?int {
            // Pest calls live at file scope, not inside functions, closures or classes
            if ($node instanceof FunctionLike || $node instanceof ClassLike) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }
            if ($node instanceof FuncCall && $node->name instanceof Name && $this->isNames($node->name, self::PEST_FUNCTIONS)) {
                $found = \true;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            return null;
        });
        return $found;
    }
    /**
     * @param  array<Arg|VariadicPlaceholder>  $args
     */
    private function createFileDeleteCall(array $args): StaticCall
    {
        return new StaticCall(new FullyQualified('Illuminate\Support\Facades\File'), 'delete', $args);
    }
}
