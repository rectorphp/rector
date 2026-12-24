<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony73\Rector\Class_;

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use Rector\Doctrine\NodeAnalyzer\AttributeFinder;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Enum\CommandMethodName;
use Rector\Symfony\Enum\SymfonyAttribute;
use Rector\Symfony\Enum\SymfonyClass;
use Rector\Symfony\Symfony73\NodeAnalyzer\CommandArgumentsResolver;
use Rector\Symfony\Symfony73\NodeAnalyzer\CommandOptionsResolver;
use Rector\Symfony\Symfony73\NodeFactory\CommandInvokeParamsFactory;
use Rector\Symfony\Symfony73\NodeTransformer\CommandUnusedInputOutputRemover;
use Rector\Symfony\Symfony73\NodeTransformer\ConsoleOptionAndArgumentMethodCallVariableReplacer;
use Rector\Symfony\Symfony73\NodeTransformer\OutputInputSymfonyStyleReplacer;
use Rector\ValueObject\MethodName;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://symfony.com/blog/new-in-symfony-7-3-invokable-commands-and-input-attributes
 *
 * @see https://github.com/symfony/symfony-docs/issues/20553
 * @see https://github.com/symfony/symfony/pull/59340
 *
 * @see \Rector\Symfony\Tests\Symfony73\Rector\Class_\InvokableCommandInputAttributeRector\InvokableCommandInputAttributeRectorTest
 */
final class InvokableCommandInputAttributeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private AttributeFinder $attributeFinder;
    /**
     * @readonly
     */
    private CommandArgumentsResolver $commandArgumentsResolver;
    /**
     * @readonly
     */
    private CommandOptionsResolver $commandOptionsResolver;
    /**
     * @readonly
     */
    private CommandInvokeParamsFactory $commandInvokeParamsFactory;
    /**
     * @readonly
     */
    private ConsoleOptionAndArgumentMethodCallVariableReplacer $consoleOptionAndArgumentMethodCallVariableReplacer;
    /**
     * @readonly
     */
    private OutputInputSymfonyStyleReplacer $outputInputSymfonyStyleReplacer;
    /**
     * @readonly
     */
    private CommandUnusedInputOutputRemover $commandUnusedInputOutputRemover;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var mixed[]
     */
    private const MIGRATED_CONFIGURE_CALLS = ['addArgument', 'addOption'];
    public function __construct(AttributeFinder $attributeFinder, CommandArgumentsResolver $commandArgumentsResolver, CommandOptionsResolver $commandOptionsResolver, CommandInvokeParamsFactory $commandInvokeParamsFactory, ConsoleOptionAndArgumentMethodCallVariableReplacer $consoleOptionAndArgumentMethodCallVariableReplacer, OutputInputSymfonyStyleReplacer $outputInputSymfonyStyleReplacer, CommandUnusedInputOutputRemover $commandUnusedInputOutputRemover, BetterNodeFinder $betterNodeFinder)
    {
        $this->attributeFinder = $attributeFinder;
        $this->commandArgumentsResolver = $commandArgumentsResolver;
        $this->commandOptionsResolver = $commandOptionsResolver;
        $this->commandInvokeParamsFactory = $commandInvokeParamsFactory;
        $this->consoleOptionAndArgumentMethodCallVariableReplacer = $consoleOptionAndArgumentMethodCallVariableReplacer;
        $this->outputInputSymfonyStyleReplacer = $outputInputSymfonyStyleReplacer;
        $this->commandUnusedInputOutputRemover = $commandUnusedInputOutputRemover;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/console', '>=7.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change Symfony Command with execute() + configure() to __invoke() with attributes', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'some_name')]
final class SomeCommand extends Command
{
    public function configure()
    {
        $this->addArgument('argument', InputArgument::REQUIRED, 'Argument description');
        $this->addOption('option', 'o', InputOption::VALUE_NONE, 'Option description');
    }

    public function execute(InputInterface $input, OutputInterface $output)
    {
        $someArgument = $input->getArgument('argument');
        $someOption = $input->getOption('option');

        // ...

        return Command::SUCCESS;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Argument;
use Symfony\Component\Console\Option;

#[AsCommand(name: 'some_name')]
final class SomeCommand
{
    public function __invoke(
        #[Argument(name: 'argument', description: 'Argument description')]
        string $argument,
        #[Option(name: 'option', shortcut: 'o', mode: Option::VALUE_NONE, description: 'Option description')]
        bool $option = false,
    ) {
        $someArgument = $argument;
        $someOption = $option;

        // ...

        return Command::SUCCESS;
    }
}
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Class_
    {
        if (!$node->extends instanceof Name) {
            return null;
        }
        // handle only direct child classes, to keep safe
        if (!$this->isName($node->extends, SymfonyClass::COMMAND)) {
            return null;
        }
        if ($this->isComplexCommand($node)) {
            return null;
        }
        // inherited constants and methods would be lost, as the class is no longer a Command
        if ($this->usesInheritedMember($node)) {
            return null;
        }
        // configure() calls other than addArgument()/addOption() would be lost, as the class is no longer a Command
        if ($this->hasNonMigratedConfigureCall($node)) {
            return null;
        }
        // as command attribute is required, its handled by previous symfony versions
        if (!$this->attributeFinder->hasAttributeByClasses($node, [SymfonyAttribute::AS_COMMAND])) {
            return null;
        }
        foreach ($node->stmts as $key => $classStmt) {
            if (!$classStmt instanceof ClassMethod) {
                continue;
            }
            if (!$this->isName($classStmt, CommandMethodName::EXECUTE)) {
                continue;
            }
            $executeClassMethod = $classStmt;
            // 1. rename execute to __invoke
            $invokeClassMethod = new ClassMethod(MethodName::INVOKE);
            $invokeClassMethod->flags |= Modifiers::PUBLIC;
            $invokeClassMethod->returnType = new Identifier('int');
            $invokeClassMethod->stmts = $classStmt->stmts;
            $invokeParams = $this->createInvokeParams($node);
            $allParams = array_merge($invokeParams, [$executeClassMethod->params[1]]);
            // optional parameters (with a default value) must be listed last, to keep a valid signature
            $invokeClassMethod->params = $this->sortRequiredParamsFirst($allParams);
            // 6. remove parent class
            $node->extends = null;
            // 7. replace input->getArgument() and input->getOption() calls with direct variable access
            $this->consoleOptionAndArgumentMethodCallVariableReplacer->replace($invokeClassMethod);
            $this->outputInputSymfonyStyleReplacer->replace($invokeClassMethod);
            $this->commandUnusedInputOutputRemover->remove($invokeClassMethod);
            $node->stmts[$key] = $invokeClassMethod;
            return $node;
        }
        return null;
    }
    /**
     * Skip commands with interact() or initialize() methods as modify the argument/option values
     */
    private function usesInheritedMember(Class_ $class): bool
    {
        foreach ($class->getMethods() as $classMethod) {
            // configure() is removed
            if ($this->isName($classMethod, CommandMethodName::CONFIGURE)) {
                continue;
            }
            $inheritedMemberNode = $this->betterNodeFinder->findFirst((array) $classMethod->stmts, function (Node $node) use ($class): bool {
                if ($node instanceof ClassConstFetch && $node->class instanceof Name && $this->isNames($node->class, ['self', 'static', 'parent'])) {
                    return !$this->isName($node->name, 'class') && !$this->hasLocalConstant($class, $node);
                }
                if ($node instanceof MethodCall && $node->var instanceof Variable && $this->isName($node->var, 'this')) {
                    return !$node->name instanceof Identifier || !$class->getMethod($node->name->toString()) instanceof ClassMethod;
                }
                if ($node instanceof StaticCall && $node->class instanceof Name && $this->isNames($node->class, ['self', 'static', 'parent'])) {
                    return $this->isName($node->class, 'parent') || !$node->name instanceof Identifier || !$class->getMethod($node->name->toString()) instanceof ClassMethod;
                }
                return \false;
            });
            if ($inheritedMemberNode instanceof Node) {
                return \true;
            }
        }
        return \false;
    }
    private function hasLocalConstant(Class_ $class, ClassConstFetch $classConstFetch): bool
    {
        foreach ($class->getConstants() as $classConst) {
            foreach ($classConst->consts as $const) {
                if ($this->isName($classConstFetch->name, $const->name->toString())) {
                    return \true;
                }
            }
        }
        return \false;
    }
    private function isComplexCommand(Class_ $class): bool
    {
        if ($class->getMethod(CommandMethodName::INTERACT) instanceof ClassMethod) {
            return \true;
        }
        return $class->getMethod(CommandMethodName::INITIALIZE) instanceof ClassMethod;
    }
    private function hasNonMigratedConfigureCall(Class_ $class): bool
    {
        $configureClassMethod = $class->getMethod(CommandMethodName::CONFIGURE);
        if (!$configureClassMethod instanceof ClassMethod) {
            return \false;
        }
        foreach ((array) $configureClassMethod->stmts as $stmt) {
            if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
                return \true;
            }
            if (!$this->isFluentArgumentOptionChain($stmt->expr)) {
                return \true;
            }
        }
        return \false;
    }
    private function removeConfigureClassMethodIfNotUseful(Class_ $class): void
    {
        foreach ($class->stmts as $key => $stmt) {
            if (!$stmt instanceof ClassMethod) {
                continue;
            }
            if (!$this->isName($stmt->name, CommandMethodName::CONFIGURE)) {
                continue;
            }
            foreach ((array) $stmt->stmts as $innerKey => $innerStmt) {
                if (!$innerStmt instanceof Expression) {
                    continue;
                }
                $expr = $innerStmt->expr;
                if (!$expr instanceof MethodCall) {
                    continue;
                }
                if ($this->isFluentArgumentOptionChain($expr)) {
                    unset($stmt->stmts[$innerKey]);
                    continue;
                }
                if ($this->isName($expr->var, 'this') && $this->isNames($expr->name, self::MIGRATED_CONFIGURE_CALLS)) {
                    unset($stmt->stmts[$innerKey]);
                }
            }
            // 2. if configure() has became empty → remove the method itself
            if ($stmt->stmts === [] || $stmt->stmts === null) {
                unset($class->stmts[$key]);
            }
            return;
        }
    }
    private function isFluentArgumentOptionChain(MethodCall $methodCall): bool
    {
        $current = $methodCall;
        while ($current instanceof MethodCall) {
            // every link must be addArgument() or addOption()
            if (!$this->isNames($current->name, self::MIGRATED_CONFIGURE_CALLS)) {
                return \false;
            }
            // go one step left
            $current = $current->var;
        }
        // the left-most var must be $this
        return $current instanceof Variable && $this->isName($current, 'this');
    }
    /**
     * @param Param[] $params
     * @return Param[]
     */
    private function sortRequiredParamsFirst(array $params): array
    {
        $requiredParams = [];
        $optionalParams = [];
        foreach ($params as $param) {
            if ($param->default instanceof Expr) {
                $optionalParams[] = $param;
            } else {
                $requiredParams[] = $param;
            }
        }
        return array_merge($requiredParams, $optionalParams);
    }
    /**
     * @return Param[]
     */
    private function createInvokeParams(Class_ $class): array
    {
        // 1. fetch configure method to get arguments and options metadata
        $configureClassMethod = $class->getMethod(CommandMethodName::CONFIGURE);
        if ($configureClassMethod instanceof ClassMethod) {
            // 2. create arguments and options parameters
            $commandArguments = $this->commandArgumentsResolver->resolve($configureClassMethod);
            $commandOptions = $this->commandOptionsResolver->resolve($configureClassMethod);
            // 3. remove configure() method
            $this->removeConfigureClassMethodIfNotUseful($class);
            // 4. decorate __invoke method with attributes
            return $this->commandInvokeParamsFactory->createParams($commandArguments, $commandOptions);
        }
        return [];
    }
}
