<?php

namespace RectorLaravel\Rector\ArrayDimFetch;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Unset_;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeVisitor\ArrayDimFetchContextNodeVisitor;
use RectorLaravel\Tests\Rector\ArrayDimFetch\SessionVariableToSessionFacadeRector\SessionVariableToSessionFacadeRectorTest;
/**
 * @see SessionVariableToSessionFacadeRectorTest
 */
final class SessionVariableToSessionFacadeRector extends AbstractRector
{
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    public function __construct(SideEffectNodeDetector $sideEffectNodeDetector)
    {
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change PHP session usage to Session Facade methods', [new CodeSample(<<<'CODE_SAMPLE'
$_SESSION['key'];
$_SESSION['key'] = 'value';
$_SESSION;
session_regenerate_id();
session_unset();
session_destroy();
session_start();
unset($_SESSION['key']);
isset($_SESSION['key']);
unset($_SESSION['first'], $_SESSION['second']);
isset($_SESSION['first'], $_SESSION['second']);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
\Illuminate\Support\Facades\Session::get('key');
\Illuminate\Support\Facades\Session::put('key', 'value');
\Illuminate\Support\Facades\Session::all();
\Illuminate\Support\Facades\Session::regenerate();
\Illuminate\Support\Facades\Session::flush();
\Illuminate\Support\Facades\Session::destroy();
\Illuminate\Support\Facades\Session::start();
\Illuminate\Support\Facades\Session::forget('key');
\Illuminate\Support\Facades\Session::has('key');
\Illuminate\Support\Facades\Session::forget(['first', 'second']);
\Illuminate\Support\Facades\Session::has(['first', 'second']);
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [Isset_::class, Unset_::class, ArrayDimFetch::class, Assign::class, FuncCall::class, Variable::class];
    }
    /**
     * @param  ArrayDimFetch|Assign|FuncCall|Isset_|Unset_|Variable  $node
     * @return \PhpParser\Node\Expr\StaticCall|\PhpParser\Node\Stmt\Expression|null
     */
    public function refactor(Node $node)
    {
        if ($node instanceof ArrayDimFetch) {
            return $this->processDimFetch($node);
        }
        if ($node instanceof FuncCall) {
            return $this->processFunction($node);
        }
        if ($node instanceof Isset_) {
            return $this->processIsset($node);
        }
        if ($node instanceof Unset_) {
            $return = $this->processUnset($node);
            if ($return instanceof StaticCall) {
                return new Expression($return);
            }
            return $return;
        }
        if ($node instanceof Variable) {
            return $this->processVariable($node);
        }
        return $this->processAssign($node);
    }
    public function processDimFetch(ArrayDimFetch $arrayDimFetch): ?StaticCall
    {
        // skip contexts that require a variable, e.g. $_SESSION['key'] .= 'x'; plain assignments
        // are handled on the Assign node itself
        if ($arrayDimFetch->getAttribute(ArrayDimFetchContextNodeVisitor::IS_IN_WRITE_CONTEXT) === \true) {
            return null;
        }
        if ($arrayDimFetch->getAttribute(ArrayDimFetchContextNodeVisitor::IS_IN_INTERPOLATED_STRING) === \true) {
            return null;
        }
        if (!$this->isName($arrayDimFetch->var, '_SESSION')) {
            return null;
        }
        if (!$arrayDimFetch->dim instanceof Expr) {
            return null;
        }
        return $this->nodeFactory->createStaticCall('Illuminate\Support\Facades\Session', 'get', [new Arg($arrayDimFetch->dim)]);
    }
    private function processAssign(Assign $assign): ?StaticCall
    {
        $dimFetch = $assign->var;
        if (!$dimFetch instanceof ArrayDimFetch || !$this->isName($dimFetch->var, '_SESSION')) {
            return null;
        }
        if (!$dimFetch->dim instanceof Expr) {
            return null;
        }
        return $this->nodeFactory->createStaticCall('Illuminate\Support\Facades\Session', 'put', [new Arg($dimFetch->dim), new Arg($assign->expr)]);
    }
    private function processFunction(FuncCall $funcCall): ?StaticCall
    {
        if (!$this->isNames($funcCall, ['session_regenerate_id', 'session_unset', 'session_destroy', 'session_start'])) {
            return null;
        }
        $method = $this->getName($funcCall);
        switch ($method) {
            case 'session_regenerate_id':
                $replacementMethod = 'regenerate';
                break;
            case 'session_unset':
                $replacementMethod = 'flush';
                break;
            case 'session_destroy':
                $replacementMethod = 'destroy';
                break;
            case 'session_start':
                $replacementMethod = 'start';
                break;
            default:
                $replacementMethod = null;
                break;
        }
        if ($replacementMethod === null) {
            return null;
        }
        return $this->nodeFactory->createStaticCall('Illuminate\Support\Facades\Session', $replacementMethod);
    }
    private function processIsset(Isset_ $isset): ?StaticCall
    {
        // isset() stops at the first missing value, but an array evaluates all its keys
        foreach (array_slice($isset->vars, 1) as $var) {
            if ($this->sideEffectNodeDetector->detect($var)) {
                return null;
            }
        }
        return $this->createSessionCallWithKeys('has', $isset->vars);
    }
    private function processUnset(Unset_ $unset): ?StaticCall
    {
        return $this->createSessionCallWithKeys('forget', $unset->vars);
    }
    /**
     * @param  Expr[]  $vars
     */
    private function createSessionCallWithKeys(string $method, array $vars): ?StaticCall
    {
        $keys = [];
        foreach ($vars as $var) {
            // any other value would be lost, e.g. $user in unset($_SESSION['user_id'], $user)
            if (!$var instanceof ArrayDimFetch || !$this->isName($var->var, '_SESSION')) {
                return null;
            }
            if (!$var->dim instanceof Expr) {
                return null;
            }
            $keys[] = $var->dim;
        }
        return $this->nodeFactory->createStaticCall('Illuminate\Support\Facades\Session', $method, [new Arg(count($keys) === 1 ? $keys[0] : $this->nodeFactory->createArray($keys))]);
    }
    private function processVariable(Variable $variable): ?StaticCall
    {
        if ($variable->getAttribute(ArrayDimFetchContextNodeVisitor::IS_INSIDE_ARRAY_DIM_FETCH_WITH_DIM_NOT_EXPR) === \true) {
            return null;
        }
        if ($variable->getAttribute(ArrayDimFetchContextNodeVisitor::IS_IN_WRITE_CONTEXT) === \true) {
            return null;
        }
        if ($variable->getAttribute(ArrayDimFetchContextNodeVisitor::IS_IN_INTERPOLATED_STRING) === \true) {
            return null;
        }
        if (!$this->isName($variable, '_SESSION')) {
            return null;
        }
        return $this->nodeFactory->createStaticCall('Illuminate\Support\Facades\Session', 'all');
    }
}
