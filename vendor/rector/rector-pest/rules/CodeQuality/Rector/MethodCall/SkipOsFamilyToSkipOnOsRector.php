<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use Rector\Pest\NodeAnalyzer\TestCallAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\MethodCall\SkipOsFamilyToSkipOnOsRector\SkipOsFamilyToSkipOnOsRectorTest
 */
final class SkipOsFamilyToSkipOnOsRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestCallAnalyzer $testCallAnalyzer;
    /**
     * @var array<string, string>
     */
    private const SKIP_METHOD_BY_OS_FAMILY = ['Windows' => 'skipOnWindows', 'Darwin' => 'skipOnMac', 'Linux' => 'skipOnLinux'];
    public function __construct(TestCallAnalyzer $testCallAnalyzer)
    {
        $this->testCallAnalyzer = $testCallAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('pestphp/pest', '>=2.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change skip() on a PHP_OS_FAMILY check to skipOnWindows(), skipOnMac() or skipOnLinux()', [new CodeSample(<<<'CODE_SAMPLE'
it('works', function () {
    expect(true)->toBeTrue();
})->skip(PHP_OS_FAMILY === 'Windows');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
it('works', function () {
    expect(true)->toBeTrue();
})->skipOnWindows();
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
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if (!$this->isName($node->name, 'skip') || $node->isFirstClassCallable()) {
            return null;
        }
        // a custom message would be lost, skipOn*() has its own
        $args = $node->getArgs();
        if (count($args) !== 1 || $args[0]->unpack || $args[0]->name instanceof Identifier) {
            return null;
        }
        $osFamily = $this->matchOsFamilyCheck($args[0]->value);
        if ($osFamily === null || !isset(self::SKIP_METHOD_BY_OS_FAMILY[$osFamily])) {
            return null;
        }
        if (!$this->testCallAnalyzer->isRootedInTestFuncCall($node->var)) {
            return null;
        }
        $node->name = new Identifier(self::SKIP_METHOD_BY_OS_FAMILY[$osFamily]);
        $node->args = [];
        return $node;
    }
    private function matchOsFamilyCheck(Expr $expr): ?string
    {
        if (!$expr instanceof Identical && !$expr instanceof Equal) {
            return null;
        }
        foreach ([[$expr->left, $expr->right], [$expr->right, $expr->left]] as [$constant, $osFamily]) {
            if ($constant instanceof ConstFetch && $this->isName($constant, 'PHP_OS_FAMILY') && $osFamily instanceof String_) {
                return $osFamily->value;
            }
        }
        return null;
    }
}
