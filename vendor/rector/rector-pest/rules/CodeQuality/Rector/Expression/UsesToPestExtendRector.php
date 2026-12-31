<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Reflection\ReflectionProvider;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\UsesToPestExtendRector\UsesToPestExtendRectorTest
 */
final class UsesToPestExtendRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('pestphp/pest', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change uses() to pest()->extend() for a class and pest()->use() for traits', [new CodeSample(<<<'CODE_SAMPLE'
uses(TestCase::class, RefreshDatabase::class)->in('Feature');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class];
    }
    /**
     * @param Expression $node
     */
    public function refactor(Node $node): ?Expression
    {
        $chainedNames = [];
        $firstMethodCall = null;
        $expr = $node->expr;
        while ($expr instanceof MethodCall) {
            $chainedNames[] = $this->getName($expr->name);
            $firstMethodCall = $expr;
            $expr = $expr->var;
        }
        if (!$expr instanceof FuncCall || !$this->isName($expr, 'uses') || $expr->isFirstClassCallable()) {
            return null;
        }
        // UsesCompactToPrinterCompactRector changes this one
        if (in_array('compact', $chainedNames, \true)) {
            return null;
        }
        // without in(), uses() in Pest.php applies to no test, where pest() applies to the whole directory
        if (basename($this->getFile()->getFilePath()) === 'Pest.php' && !in_array('in', $chainedNames, \true)) {
            return null;
        }
        $pestCall = $this->createPestCall($expr);
        if (!$pestCall instanceof MethodCall) {
            return null;
        }
        if ($firstMethodCall instanceof MethodCall) {
            $firstMethodCall->var = $pestCall;
        } else {
            $node->expr = $pestCall;
        }
        return $node;
    }
    private function createPestCall(FuncCall $usesCall): ?MethodCall
    {
        $classArgs = [];
        $traitArgs = [];
        foreach ($usesCall->getArgs() as $arg) {
            $isTrait = $this->isTrait($arg);
            if ($isTrait === null) {
                return null;
            }
            if ($isTrait) {
                $traitArgs[] = $arg;
            } else {
                $classArgs[] = $arg;
            }
        }
        $pestCall = null;
        foreach (['extend' => $classArgs, 'use' => $traitArgs] as $methodName => $args) {
            if ($args !== []) {
                $pestCall = new MethodCall($pestCall ?? new FuncCall(new Name('pest')), new Identifier($methodName), $args);
            }
        }
        return $pestCall;
    }
    private function isTrait(Arg $arg): ?bool
    {
        if ($arg->unpack || $arg->name instanceof Identifier || !$this->isClassConstant($arg->value)) {
            return null;
        }
        $className = $this->getName($arg->value->class);
        if ($className === null || !$this->reflectionProvider->hasClass($className)) {
            return null;
        }
        return $this->reflectionProvider->getClass($className)->isTrait();
    }
    /**
     * @phpstan-assert-if-true ClassConstFetch $expr
     */
    private function isClassConstant(Expr $expr): bool
    {
        return $expr instanceof ClassConstFetch && $this->isName($expr->name, 'class');
    }
}
