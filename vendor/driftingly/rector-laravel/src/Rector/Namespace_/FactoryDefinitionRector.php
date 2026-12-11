<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Namespace_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Nop;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\FileNode;
use Rector\RuleDoc\CodeSample\ConfiguredCodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeFactory\ModelFactoryNodeFactory;
use RectorLaravel\Tests\Rector\Namespace_\FactoryDefinitionRector\FactoryDefinitionRectorTest;
use RectorPrefix202612\Webmozart\Assert\Assert;
/**
 * @changelog https://laravel.com/docs/7.x/database-testing#writing-factories
 * @changelog https://laravel.com/docs/8.x/database-testing#defining-model-factories
 *
 * @see FactoryDefinitionRectorTest
 */
final class FactoryDefinitionRector extends AbstractRector implements ConfigurableRectorInterface
{
    /**
     * @readonly
     */
    private ModelFactoryNodeFactory $modelFactoryNodeFactory;
    /**
     * @var string
     */
    public const FACTORY_NAMESPACE = 'namespace';
    /**
     * @var string
     */
    public const MODELS = 'models';
    /**
     * @var string[]
     */
    private array $allowList = [];
    private ?string $namespace = null;
    public function __construct(ModelFactoryNodeFactory $modelFactoryNodeFactory)
    {
        $this->modelFactoryNodeFactory = $modelFactoryNodeFactory;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Upgrade legacy factories to support classes.', [new ConfiguredCodeSample(<<<'CODE_SAMPLE'
use Faker\Generator as Faker;

$factory->define(App\User::class, function (Faker $faker) {
    return [
        'name' => $faker->name,
        'email' => $faker->unique()->safeEmail,
    ];
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Faker\Generator as Faker;

class UserFactory extends \Illuminate\Database\Eloquent\Factories\Factory
{
    protected $model = App\User::class;
    public function definition()
    {
        return [
            'name' => $this->faker->name,
            'email' => $this->faker->unique()->safeEmail,
        ];
    }
}
CODE_SAMPLE
, ['RectorPrefix202612\App\User']), new ConfiguredCodeSample(<<<'CODE_SAMPLE'
use Faker\Generator as Faker;

$factory->define(App\User::class, function (Faker $faker) {
    return [
        'name' => $faker->name,
    ];
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
namespace Database\Factories;

use Faker\Generator as Faker;

class UserFactory extends \Illuminate\Database\Eloquent\Factories\Factory
{
    protected $model = \App\User::class;
    public function definition()
    {
        return [
            'name' => $this->faker->name,
        ];
    }
}
CODE_SAMPLE
, [self::FACTORY_NAMESPACE => 'RectorPrefix202612\Database\Factories', self::MODELS => ['RectorPrefix202612\App\User']])]);
    }
    public function configure(array $configuration): void
    {
        if (!array_key_exists(self::FACTORY_NAMESPACE, $configuration) && !array_key_exists(self::MODELS, $configuration)) {
            Assert::allString($configuration);
            $this->allowList = $configuration;
            return;
        }
        $namespace = $configuration[self::FACTORY_NAMESPACE] ?? null;
        Assert::nullOrStringNotEmpty($namespace);
        $this->namespace = $namespace;
        $models = $configuration[self::MODELS] ?? [];
        Assert::isArray($models);
        Assert::allString($models);
        $this->allowList = $models;
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Namespace_::class, FileNode::class];
    }
    /**
     * @param  Namespace_|FileNode  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof FileNode && $node->isNamespaced()) {
            // handled in Namespace_ node
            return null;
        }
        $factoryCalls = [];
        foreach ($node->stmts as $key => $stmt) {
            if (!$stmt instanceof Expression) {
                continue;
            }
            // do not refactor if factory variable changed
            if ($this->isReAssignFactoryVariable($stmt->expr)) {
                return null;
            }
            if (!$stmt->expr instanceof MethodCall) {
                continue;
            }
            if ($this->shouldSkipExpression($stmt->expr)) {
                continue;
            }
            /** @var Arg $firstArg */
            $firstArg = $stmt->expr->args[0];
            $name = $this->getNameFromClassConstFetch($firstArg->value);
            if (!$name instanceof Name) {
                continue;
            }
            if (!$this->isAllowedByAllowList($name)) {
                return null;
            }
            $factoryCalls[$key] = $stmt->expr;
        }
        if ($factoryCalls === []) {
            return null;
        }
        $shouldAddNamespace = $node instanceof FileNode && $this->namespace !== null;
        if ($shouldAddNamespace) {
            // names would resolve against the new namespace otherwise
            $this->fullyQualifyClassNames($node->stmts);
        }
        $factories = [];
        foreach ($factoryCalls as $key => $factoryCall) {
            /** @var Arg $firstArg */
            $firstArg = $factoryCall->args[0];
            /** @var Name $name */
            $name = $this->getNameFromClassConstFetch($firstArg->value);
            $factories[$name->toString()] ??= $this->createFactory($name->getLast(), $firstArg->value);
            $this->processFactoryConfiguration($factories[$name->toString()], $factoryCall);
            unset($node->stmts[$key]);
        }
        $node->stmts = array_values(array_merge($node->stmts, $factories));
        if ($shouldAddNamespace) {
            $node->stmts = $this->wrapInNamespace($node->stmts, (string) $this->namespace);
        }
        return $node;
    }
    /**
     * @param  Stmt[]  $stmts
     */
    private function fullyQualifyClassNames(array $stmts): void
    {
        $skippedNameIds = [];
        $this->traverseNodesWithCallable($stmts, static function (Node $node) use (&$skippedNameIds): ?FullyQualified {
            // unqualified functions and constants fall back to global namespace
            if (($node instanceof FuncCall || $node instanceof ConstFetch) && $node->name instanceof Name) {
                $skippedNameIds[spl_object_id($node->name)] = \true;
                return null;
            }
            if (!$node instanceof FullyQualified || isset($skippedNameIds[spl_object_id($node)])) {
                return null;
            }
            // already written fully qualified
            $originalName = $node->getAttribute(AttributeKey::ORIGINAL_NAME);
            if (!$originalName instanceof Name || $originalName instanceof FullyQualified) {
                return null;
            }
            return new FullyQualified($node->toString());
        });
    }
    /**
     * @param  Stmt[]  $stmts
     * @return Stmt[]
     */
    private function wrapInNamespace(array $stmts, string $namespace): array
    {
        $declares = [];
        $namespaceStmts = [];
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Declare_) {
                $declares[] = $stmt;
                continue;
            }
            $namespaceStmts[] = $stmt;
        }
        if ($declares !== []) {
            $declares[] = new Nop();
        }
        return array_merge($declares, [new Namespace_(new Name($namespace), $namespaceStmts)]);
    }
    private function isReAssignFactoryVariable(Expr $expr): bool
    {
        if (!$expr instanceof Assign) {
            return \false;
        }
        return $this->isName($expr->var, 'factory');
    }
    private function shouldSkipExpression(MethodCall $methodCall): bool
    {
        if (!isset($methodCall->args[0])) {
            return \true;
        }
        if (!$methodCall->args[0] instanceof Arg) {
            return \true;
        }
        if (!$methodCall->args[0]->value instanceof ClassConstFetch) {
            return \true;
        }
        return !$this->isNames($methodCall->name, ['define', 'state', 'afterMaking', 'afterCreating']);
    }
    private function getNameFromClassConstFetch(Expr $expr): ?Name
    {
        if (!$expr instanceof ClassConstFetch) {
            return null;
        }
        if ($expr->class instanceof Expr) {
            return null;
        }
        return $expr->class;
    }
    private function isAllowedByAllowList(Name $name): bool
    {
        return $this->allowList === [] || $this->isNames($name, $this->allowList);
    }
    private function createFactory(string $name, Expr $expr): Class_
    {
        return $this->modelFactoryNodeFactory->createEmptyFactory($name, $expr);
    }
    private function processFactoryConfiguration(Class_ $class, MethodCall $methodCall): void
    {
        if (!$this->isName($methodCall->var, 'factory')) {
            return;
        }
        if ($this->isName($methodCall->name, 'define')) {
            $this->addDefinition($class, $methodCall);
        }
        if ($this->isName($methodCall->name, 'state')) {
            $this->addState($class, $methodCall);
        }
        if (!$this->isNames($methodCall->name, ['afterMaking', 'afterCreating'])) {
            return;
        }
        $name = $this->getName($methodCall->name);
        if ($name === null) {
            return;
        }
        $this->appendAfterCalling($class, $methodCall, $name);
    }
    private function addDefinition(Class_ $class, MethodCall $methodCall): void
    {
        if (!isset($methodCall->args[1])) {
            return;
        }
        if (!$methodCall->args[1] instanceof Arg) {
            return;
        }
        $callable = $methodCall->args[1]->value;
        if (!$callable instanceof Closure && !$callable instanceof ArrowFunction) {
            return;
        }
        $class->stmts[] = $this->modelFactoryNodeFactory->createDefinition($callable);
    }
    private function addState(Class_ $class, MethodCall $methodCall): void
    {
        $classMethod = $this->modelFactoryNodeFactory->createStateMethod($methodCall);
        if (!$classMethod instanceof ClassMethod) {
            return;
        }
        $class->stmts[] = $classMethod;
    }
    private function appendAfterCalling(Class_ $class, MethodCall $methodCall, string $name): void
    {
        if (!isset($methodCall->args[1])) {
            return;
        }
        if (!$methodCall->args[1] instanceof Arg) {
            return;
        }
        $callable = $methodCall->args[1]->value;
        if (!$callable instanceof Closure && !$callable instanceof ArrowFunction) {
            return;
        }
        $method = $class->getMethod('configure');
        if (!$method instanceof ClassMethod) {
            $method = $this->modelFactoryNodeFactory->createEmptyConfigure();
            $class->stmts[] = $method;
        }
        $this->modelFactoryNodeFactory->appendConfigure($method, $name, $callable);
    }
}
