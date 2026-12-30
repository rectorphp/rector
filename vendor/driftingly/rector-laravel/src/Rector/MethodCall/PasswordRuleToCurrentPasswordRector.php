<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Type\ObjectType;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\PasswordRuleToCurrentPasswordRector\PasswordRuleToCurrentPasswordRectorTest;
/**
 * @see https://laravel.com/docs/9.x/upgrade#the-password-rule
 * @see PasswordRuleToCurrentPasswordRectorTest
 */
final class PasswordRuleToCurrentPasswordRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=9.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename the "password" validation rule to "current_password"', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Foundation\Http\FormRequest;

class DeleteAccountRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'password' => 'required|password',
        ];
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Foundation\Http\FormRequest;

class DeleteAccountRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'password' => 'required|current_password',
        ];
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
        return [Class_::class, MethodCall::class, StaticCall::class, FuncCall::class];
    }
    /**
     * @param  Class_|MethodCall|StaticCall|FuncCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof Class_) {
            return $this->refactorFormRequest($node);
        }
        if ($node->isFirstClassCallable()) {
            return null;
        }
        $rules = $this->matchRulesArg($node);
        if (!$rules instanceof Array_ || !$this->refactorRules($rules)) {
            return null;
        }
        return $node;
    }
    private function refactorFormRequest(Class_ $class): ?Class_
    {
        $rulesClassMethod = $class->getMethod('rules');
        if (!$rulesClassMethod instanceof ClassMethod || !$this->isObjectType($class, new ObjectType('Illuminate\Foundation\Http\FormRequest'))) {
            return null;
        }
        $hasChanged = \false;
        foreach ($this->betterNodeFinder->findReturnsScoped($rulesClassMethod) as $return) {
            if ($return->expr instanceof Array_ && $this->refactorRules($return->expr)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $class : null;
    }
    /**
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function matchRulesArg($call): ?Expr
    {
        $args = $call->getArgs();
        if ($call instanceof FuncCall) {
            return $this->isName($call, 'validator') ? $this->matchPositionalArg($args, 1) : null;
        }
        if ($call instanceof StaticCall) {
            return $this->isName($call->name, 'make') && $this->isName($call->class, 'Illuminate\Support\Facades\Validator') ? $this->matchPositionalArg($args, 1) : null;
        }
        if ($this->isName($call->name, 'make')) {
            return $this->isObjectType($call->var, new ObjectType('Illuminate\Contracts\Validation\Factory')) ? $this->matchPositionalArg($args, 1) : null;
        }
        if (!$this->isNames($call->name, ['validate', 'validateWithBag'])) {
            return null;
        }
        $isRequestCall = $this->isObjectType($call->var, new ObjectType('Illuminate\Http\Request'));
        // $this->validate($request, [...]) of the ValidatesRequests trait
        if (!$isRequestCall && !$this->isName($call->var, 'this')) {
            return null;
        }
        $position = $isRequestCall ? 0 : 1;
        return $this->matchPositionalArg($args, $this->isName($call->name, 'validateWithBag') ? $position + 1 : $position);
    }
    /**
     * @param  Arg[]  $args
     */
    private function matchPositionalArg(array $args, int $position): ?Expr
    {
        foreach ($args as $arg) {
            if ($arg->unpack || $arg->name !== null) {
                return null;
            }
        }
        return ($nullsafeVariable1 = $args[$position] ?? null) ? $nullsafeVariable1->value : null;
    }
    private function refactorRules(Array_ $rules): bool
    {
        $hasChanged = \false;
        foreach ($rules->items as $arrayItem) {
            if (!$arrayItem->key instanceof Expr) {
                continue;
            }
            $ruleItems = $arrayItem->value instanceof Array_ ? $arrayItem->value->items : [$arrayItem];
            foreach ($ruleItems as $ruleItem) {
                if (!$ruleItem->value instanceof String_) {
                    continue;
                }
                $renamedRules = $this->renameRules($ruleItem->value->value);
                if ($renamedRules !== $ruleItem->value->value) {
                    $ruleItem->value = new String_($renamedRules);
                    $hasChanged = \true;
                }
            }
        }
        return $hasChanged;
    }
    private function renameRules(string $rules): string
    {
        // the pipe of a regex is not a separator
        if (strpos($rules, 'regex:') !== \false) {
            return $rules;
        }
        return implode('|', array_map(static fn(string $rule): string => $rule === 'password' || strncmp($rule, 'password:', strlen('password:')) === 0 ? 'current_' . $rule : $rule, explode('|', $rules)));
    }
}
