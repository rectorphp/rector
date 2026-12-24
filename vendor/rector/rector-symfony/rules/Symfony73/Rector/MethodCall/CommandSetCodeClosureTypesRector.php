<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony73\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Type\ObjectType;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\TypeDeclaration\TypeInferer\SilentVoidResolver;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/7.4/UPGRADE-7.3.md#console
 * @see \Rector\Symfony\Tests\Symfony73\Rector\MethodCall\CommandSetCodeClosureTypesRector\CommandSetCodeClosureTypesRectorTest
 */
final class CommandSetCodeClosureTypesRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private SilentVoidResolver $silentVoidResolver;
    /**
     * @var string
     */
    private const COMMAND_CLASS = 'Symfony\Component\Console\Command\Command';
    /**
     * @var string[]
     */
    private const PARAM_TYPES = ['Symfony\Component\Console\Input\InputInterface', 'Symfony\Component\Console\Output\OutputInterface'];
    public function __construct(BetterNodeFinder $betterNodeFinder, SilentVoidResolver $silentVoidResolver)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->silentVoidResolver = $silentVoidResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/console', '>=7.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add input/output param types and int return type to closure or arrow function passed to Command::setCode()', [new CodeSample(<<<'CODE_SAMPLE'
$command->setCode(function ($input, $output) {
    $output->writeln('hello');
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$command->setCode(function (\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int {
    $output->writeln('hello');
    return \Symfony\Component\Console\Command\Command::SUCCESS;
});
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
        if (!$this->isName($node->name, 'setCode')) {
            return null;
        }
        if ($node->isPartialFunctionApplication() || count($node->getRawArgs()) !== 1) {
            return null;
        }
        $closure = $node->getArgs()[0]->value;
        if (!$closure instanceof Closure && !$closure instanceof ArrowFunction) {
            return null;
        }
        if (count($closure->params) > 2) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType(self::COMMAND_CLASS))) {
            return null;
        }
        $hasChanged = \false;
        foreach ($closure->params as $position => $param) {
            if ($param->type !== null || $param->variadic) {
                continue;
            }
            $param->type = new FullyQualified(self::PARAM_TYPES[$position]);
            $hasChanged = \true;
        }
        if (!$closure->returnType instanceof Node && $this->refactorReturnType($closure)) {
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\ArrowFunction|\PhpParser\Node\Expr\Closure $closure
     */
    private function refactorReturnType($closure): bool
    {
        if ($closure instanceof ArrowFunction) {
            if (!$this->getType($closure->expr)->isInteger()->yes()) {
                return \false;
            }
            $closure->returnType = new Identifier('int');
            return \true;
        }
        if ($this->betterNodeFinder->hasInstancesOfInFunctionLikeScoped($closure, [Yield_::class, YieldFrom::class])) {
            return \false;
        }
        $returns = $this->betterNodeFinder->findReturnsScoped($closure);
        // no return means status code 0, keep it explicit
        if ($returns === []) {
            $closure->stmts[] = new Return_(new ClassConstFetch(new FullyQualified(self::COMMAND_CLASS), 'SUCCESS'));
            $closure->returnType = new Identifier('int');
            return \true;
        }
        // end of closure can be reached, returning null
        if ($this->silentVoidResolver->hasSilentVoid($closure)) {
            return \false;
        }
        foreach ($returns as $return) {
            if (!$return->expr instanceof Expr) {
                return \false;
            }
            if (!$this->getType($return->expr)->isInteger()->yes()) {
                return \false;
            }
        }
        $closure->returnType = new Identifier('int');
        return \true;
    }
}
