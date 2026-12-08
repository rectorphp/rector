<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\ValidateToValidateResolvedRector\ValidateToValidateResolvedRectorTest;
/**
 * Calls with arguments go to the Request::validate() macro, so only the no-argument calls are renamed
 *
 * @see ValidateToValidateResolvedRectorTest
 */
final class ValidateToValidateResolvedRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=5.6 <6.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename the no-argument validate() call on ValidatesWhenResolved to validateResolved()', [new CodeSample(<<<'CODE_SAMPLE'
/** @var \Illuminate\Foundation\Http\FormRequest $formRequest */
$formRequest->validate();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
/** @var \Illuminate\Foundation\Http\FormRequest $formRequest */
$formRequest->validateResolved();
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
    public function refactor(Node $node): ?Node
    {
        if (!$this->isName($node->name, 'validate') || $node->args !== []) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Illuminate\Validation\ValidatesWhenResolvedTrait')) && !$this->isObjectType($node->var, new ObjectType('Illuminate\Contracts\Validation\ValidatesWhenResolved'))) {
            return null;
        }
        $node->name = new Identifier('validateResolved');
        return $node;
    }
}
