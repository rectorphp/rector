<?php

declare (strict_types=1);
namespace Rector\Php55\Rector\String_;

use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\Enum\ObjectReference;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\CodeSample\ConfiguredCodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\TypeDeclarationDocblocks\Enum\TestClassName;
use Rector\TypeDeclarationDocblocks\NodeFinder\DataProviderMethodsFinder;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use RectorPrefix202612\Webmozart\Assert\Assert;
/**
 * @see \Rector\Tests\Php55\Rector\String_\StringClassNameToClassConstantRector\StringClassNameToClassConstantRectorTest
 */
final class StringClassNameToClassConstantRector extends AbstractRector implements MinPhpVersionInterface, ConfigurableRectorInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private DataProviderMethodsFinder $dataProviderMethodsFinder;
    /**
     * PHPUnit methods comparing the expected message as plain text, the *Matches() ones take a pattern;
     * keyed by lowercase name
     *
     * @var array<string, true>
     */
    private const EXPECT_MESSAGE_METHODS = ['expectexceptionmessage' => \true, 'expectuserdeprecationmessage' => \true, 'expectdeprecationmessage' => \true, 'expecterrormessage' => \true, 'expectwarningmessage' => \true, 'expectnoticemessage' => \true];
    /**
     * @var string
     */
    private const TEST_WITH_ATTRIBUTE = 'PHPUnit\Framework\Attributes\TestWith';
    /**
     * Qualified class name standing on its own, not part of a longer name or a namespace prefix
     * @var string
     */
    private const EMBEDDED_CLASS_NAME_REGEX = '#(?<![\w\x80-\xff])(?<![\w\x80-\xff\\\\]\\\\)([a-zA-Z_\x80-\xff][\w\x80-\xff]*+(?:\\\\[a-zA-Z_\x80-\xff][\w\x80-\xff]*+)++)(?![\w\x80-\xff\\\\])#';
    /**
     * @var string[]
     */
    private array $classesToSkip = [];
    public function __construct(ReflectionProvider $reflectionProvider, ReflectionResolver $reflectionResolver, DataProviderMethodsFinder $dataProviderMethodsFinder)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->reflectionResolver = $reflectionResolver;
        $this->dataProviderMethodsFinder = $dataProviderMethodsFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace string class names by `<class>::class` constant', [new ConfiguredCodeSample(<<<'CODE_SAMPLE'
class AnotherClass
{
}

class SomeClass
{
    public function run()
    {
        return 'AnotherClass';
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class AnotherClass
{
}

class SomeClass
{
    public function run()
    {
        return \AnotherClass::class;
    }
}
CODE_SAMPLE
, ['ClassName', 'AnotherClassName']), new CodeSample(<<<'CODE_SAMPLE'
namespace App;

class SomeController
{
    public function run()
    {
        return 'App\SomeController::indexAction';
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
namespace App;

class SomeController
{
    public function run()
    {
        return self::class . '::indexAction';
    }
}
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test()
    {
        $this->expectExceptionMessage('The "App\SomeController::run()" method failed');
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test()
    {
        $this->expectExceptionMessage('The "' . \App\SomeController::class . '::run()" method failed');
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
        return [String_::class, Concat::class, MethodCall::class, StaticCall::class, Attribute::class, Class_::class];
    }
    /**
     * @param String_|Concat|MethodCall|StaticCall|Attribute|Class_ $node
     * @return \PhpParser\Node\Attribute|\PhpParser\Node\Expr\BinaryOp\Concat|\PhpParser\Node\Expr\ClassConstFetch|\PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall|\PhpParser\Node\Stmt\Class_|null
     */
    public function refactor(Node $node)
    {
        if ($node instanceof Concat) {
            return $this->refactorMethodPrefix($node);
        }
        if ($node instanceof MethodCall || $node instanceof StaticCall) {
            return $this->refactorExpectedMessage($node) ? $node : null;
        }
        if ($node instanceof Attribute) {
            // names are resolved to fully qualified on parsing, compare directly
            if (strcasecmp($node->name->toString(), self::TEST_WITH_ATTRIBUTE) !== 0) {
                return null;
            }
            return $this->refactorEmbeddedClassNames($node->args) ? $node : null;
        }
        if ($node instanceof Class_) {
            if (!$this->hasDataProviderHint($node)) {
                return null;
            }
            $hasChanged = \false;
            foreach ($this->dataProviderMethodsFinder->findDataProviderNodesInClass($node) as $classMethod) {
                if ($this->refactorEmbeddedClassNames((array) $classMethod->stmts)) {
                    $hasChanged = \true;
                }
            }
            return $hasChanged ? $node : null;
        }
        if ($this->shouldSkipIsA($node)) {
            return null;
        }
        if (strpos($node->value, '::') !== \false) {
            return $this->refactorMethodReference($node);
        }
        $classLikeName = $node->value;
        // remove leading slash
        $classLikeName = ltrim($classLikeName, '\\');
        if ($classLikeName === '') {
            return null;
        }
        if ($this->shouldSkip($classLikeName)) {
            return null;
        }
        if ($this->isSelfClassName($node, $classLikeName)) {
            return new ClassConstFetch(new Name(ObjectReference::SELF), 'class');
        }
        $fullyQualified = new FullyQualified($classLikeName);
        return new ClassConstFetch($fullyQualified, 'class');
    }
    /**
     * @param string[] $configuration
     */
    public function configure(array $configuration): void
    {
        Assert::allString($configuration);
        $this->classesToSkip = $configuration;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_55;
    }
    private function shouldSkip(string $classLikeName): bool
    {
        // skip short class names, mostly invalid use of strings
        if (strpos($classLikeName, '\\') === \false) {
            return \true;
        }
        // possibly string
        if (ctype_lower($classLikeName[0])) {
            return \true;
        }
        if (!$this->reflectionProvider->hasClass($classLikeName)) {
            return \true;
        }
        if ($this->isIncorrectCase($classLikeName)) {
            return \true;
        }
        foreach ($this->classesToSkip as $classToSkip) {
            if (strpos($classToSkip, '*') !== \false) {
                if (fnmatch($classToSkip, $classLikeName, \FNM_NOESCAPE)) {
                    return \true;
                }
                continue;
            }
            if ($this->nodeNameResolver->isStringName($classLikeName, $classToSkip)) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * PHP class names ignore case, keep strings written with a different case than the declared class
     */
    private function isIncorrectCase(string $classLikeName): bool
    {
        $realClassName = $this->reflectionProvider->getClass($classLikeName)->getName();
        // a class alias has another name, not only another case
        return $realClassName !== $classLikeName && strcasecmp($realClassName, $classLikeName) === 0;
    }
    /**
     * 'App\SomeClass::run' => \App\SomeClass::class . '::run', or self::class . '::run' inside App\SomeClass
     */
    private function refactorMethodReference(String_ $string): ?Concat
    {
        $parts = explode('::', ltrim($string->value, '\\'));
        if (count($parts) !== 2) {
            return null;
        }
        [$className, $methodName] = $parts;
        if (preg_match('#^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$#', $methodName) !== 1) {
            return null;
        }
        return $this->createClassConcat($string, $className, '::' . $methodName);
    }
    /**
     * 'App\SomeClass::' . $method => \App\SomeClass::class . '::' . $method, or self::class inside App\SomeClass
     */
    private function refactorMethodPrefix(Concat $concat): ?Concat
    {
        if (!$concat->left instanceof String_) {
            return null;
        }
        $value = ltrim($concat->left->value, '\\');
        if (substr_compare($value, '::', -strlen('::')) !== 0 || substr_count($value, '::') !== 1) {
            return null;
        }
        $classConcat = $this->createClassConcat($concat->left, (string) substr($value, 0, -2), '::');
        if (!$classConcat instanceof Concat) {
            return null;
        }
        $concat->left = $classConcat;
        return $concat;
    }
    private function isSelfClassName(String_ $string, string $className): bool
    {
        $classReflection = $this->reflectionResolver->resolveClassReflection($string);
        if (!$classReflection instanceof ClassReflection) {
            return \false;
        }
        // self::class inside a trait is the using class, not the trait
        if ($classReflection->isAnonymous() || $classReflection->isTrait()) {
            return \false;
        }
        return $classReflection->getName() === $className;
    }
    private function createClassConcat(String_ $string, string $className, string $suffix): ?Concat
    {
        if ($this->shouldSkip($className)) {
            return null;
        }
        return new Concat($this->createClassConstFetch($string, $className), new String_($suffix));
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function refactorExpectedMessage($call): bool
    {
        if (!$call->name instanceof Identifier || !isset(self::EXPECT_MESSAGE_METHODS[$call->name->toLowerString()])) {
            return \false;
        }
        if ($call->isFirstClassCallable()) {
            return \false;
        }
        $hasChanged = \false;
        foreach ($call->getArgs() as $arg) {
            if (!$arg->value instanceof String_) {
                continue;
            }
            $expr = $this->createEmbeddedClassConcat($arg->value);
            if (!$expr instanceof Expr) {
                continue;
            }
            $arg->value = $expr;
            $hasChanged = \true;
        }
        return $hasChanged;
    }
    /**
     * Strings in slots where a concat reads the same: an argument, an array value, an operand of another concat
     *
     * @param Node[] $nodes
     */
    private function refactorEmbeddedClassNames(array $nodes): bool
    {
        $hasChanged = \false;
        $this->traverseNodesWithCallable($nodes, function (Node $node) use (&$hasChanged) {
            if (($node instanceof Arg || $node instanceof ArrayItem) && $node->value instanceof String_) {
                $expr = $this->createEmbeddedClassConcat($node->value);
                if ($expr instanceof Expr) {
                    $node->value = $expr;
                    $hasChanged = \true;
                }
            }
            if (!$node instanceof Concat) {
                return null;
            }
            if ($node->left instanceof String_) {
                $expr = $this->createEmbeddedClassConcat($node->left);
                if ($expr instanceof Expr) {
                    $node->left = $expr;
                    $hasChanged = \true;
                }
            }
            if ($node->right instanceof String_) {
                $expr = $this->createEmbeddedClassConcat($node->right);
                if ($expr instanceof Expr) {
                    $node->right = $expr;
                    $hasChanged = \true;
                }
            }
            return null;
        });
        return $hasChanged;
    }
    /**
     * 'The "App\SomeClass" failed' => 'The "' . \App\SomeClass::class . '" failed'
     */
    private function createEmbeddedClassConcat(String_ $string): ?Expr
    {
        // a qualified class name needs a backslash
        if (strpos($string->value, '\\') === \false) {
            return null;
        }
        $parts = preg_split(self::EMBEDDED_CLASS_NAME_REGEX, $string->value, -1, \PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === \false || count($parts) < 3) {
            return null;
        }
        $exprs = [];
        $text = '';
        $hasClass = \false;
        foreach ($parts as $key => $part) {
            if ($key % 2 === 0 || $this->shouldSkip($part)) {
                $text .= $part;
                continue;
            }
            if ($text !== '') {
                $exprs[] = new String_($text);
            }
            $text = '';
            $exprs[] = $this->createClassConstFetch($string, $part);
            $hasClass = \true;
        }
        if (!$hasClass) {
            return null;
        }
        if ($text !== '') {
            $exprs[] = new String_($text);
        }
        $concat = null;
        foreach ($exprs as $expr) {
            $concat = $concat instanceof Expr ? new Concat($concat, $expr) : $expr;
        }
        return $concat;
    }
    private function createClassConstFetch(String_ $string, string $className): ClassConstFetch
    {
        $class = $this->isSelfClassName($string, $className) ? new Name(ObjectReference::SELF) : new FullyQualified($className);
        return new ClassConstFetch($class, 'class');
    }
    /**
     * Cheap check before data provider lookup, which creates a PhpDocInfo for every method
     */
    private function hasDataProviderHint(Class_ $class): bool
    {
        foreach ($class->getMethods() as $classMethod) {
            foreach ($classMethod->attrGroups as $attrGroup) {
                foreach ($attrGroup->attrs as $attribute) {
                    $attributeName = $attribute->name->toString();
                    if (strcasecmp($attributeName, TestClassName::PHPUNIT_DATA_PROVIDER) === 0) {
                        return \true;
                    }
                    if (strcasecmp($attributeName, TestClassName::CODECEPTION_DATA_PROVIDER) === 0) {
                        return \true;
                    }
                }
            }
            $docComment = $classMethod->getDocComment();
            if ($docComment instanceof Doc && strpos($docComment->getText(), '@dataProvider') !== \false) {
                return \true;
            }
        }
        return \false;
    }
    private function shouldSkipIsA(String_ $string): bool
    {
        if (!$string->getAttribute(AttributeKey::IS_ARG_VALUE, \false)) {
            return \false;
        }
        $funcCallName = $string->getAttribute(AttributeKey::FROM_FUNC_CALL_NAME);
        return $funcCallName === 'is_a';
    }
}
