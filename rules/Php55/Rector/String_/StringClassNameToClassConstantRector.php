<?php

declare (strict_types=1);
namespace Rector\Php55\Rector\String_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce as AssignCoalesce;
use PhpParser\Node\Expr\AssignOp\Concat as AssignConcat;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\Const_ as ConstStmt;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Static_;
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
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use RectorPrefix202701\Webmozart\Assert\Assert;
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
     * Qualified class name standing on its own, not part of a longer name or a namespace prefix
     * @var string
     */
    private const EMBEDDED_CLASS_NAME_REGEX = '#(?<![\w\x80-\xff])(?<![\w\x80-\xff\\\\]\\\\)([a-zA-Z_\x80-\xff][\w\x80-\xff]*+(?:\\\\[a-zA-Z_\x80-\xff][\w\x80-\xff]*+)++)(?![\w\x80-\xff\\\\])#';
    /**
     * Qualified class name, nothing else
     * @var string
     */
    private const CLASS_NAME_REGEX = '#^[a-zA-Z_\x80-\xff][\w\x80-\xff]*+(?:\\\\[a-zA-Z_\x80-\xff][\w\x80-\xff]*+)++$#';
    /**
     * Starts with a class name followed by "::", a method reference left to refactorMethodReference()
     * @var string
     */
    private const METHOD_REFERENCE_START_REGEX = '#^\\\\?[a-zA-Z_\x80-\xff][\w\x80-\xff\\\\]*::#';
    /**
     * @var string[]
     */
    private array $classesToSkip = [];
    private bool $hasChanged = \false;
    public function __construct(ReflectionProvider $reflectionProvider, ReflectionResolver $reflectionResolver)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->reflectionResolver = $reflectionResolver;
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
final class SomeRepository
{
    public function run()
    {
        return 'SELECT u FROM App\Entity\User u';
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeRepository
{
    public function run()
    {
        return 'SELECT u FROM ' . \App\Entity\User::class . ' u';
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
        return [String_::class, Concat::class, Arg::class, ArrayItem::class, Assign::class, AssignConcat::class, AssignCoalesce::class, Return_::class, Echo_::class, Print_::class, ClassConst::class, ConstStmt::class, Property::class, Static_::class, Equal::class, NotEqual::class, Identical::class, NotIdentical::class, Coalesce::class, Ternary::class, Match_::class, Yield_::class, ArrowFunction::class];
    }
    /**
     * @param String_|Concat|Arg|ArrayItem|Assign|AssignConcat|AssignCoalesce|Return_|Echo_|Print_|ClassConst|ConstStmt|Property|Static_|Equal|NotEqual|Identical|NotIdentical|Coalesce|Ternary|Match_|Yield_|ArrowFunction $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof String_) {
            return $this->refactorString($node);
        }
        $this->hasChanged = \false;
        if ($node instanceof Concat && $this->refactorMethodPrefix($node) instanceof Concat) {
            $this->hasChanged = \true;
        }
        if ($node instanceof BinaryOp) {
            $node->left = $this->refactorSlot($node->left);
            $node->right = $this->refactorSlot($node->right);
        } elseif ($node instanceof Arg) {
            $node->value = $this->refactorSlot($node->value);
        } elseif ($node instanceof ClassConst || $node instanceof ConstStmt) {
            foreach ($node->consts as $const) {
                $const->value = $this->refactorSlot($const->value);
            }
        } elseif ($node instanceof ArrayItem) {
            $node->key = $this->refactorNullableSlot($node->key);
            $node->value = $this->refactorSlot($node->value);
        } elseif ($node instanceof Yield_) {
            $node->key = $this->refactorNullableSlot($node->key);
            $node->value = $this->refactorNullableSlot($node->value);
        } elseif ($node instanceof Return_) {
            $node->expr = $this->refactorNullableSlot($node->expr);
        } elseif ($node instanceof Property) {
            foreach ($node->props as $propertyItem) {
                $propertyItem->default = $this->refactorNullableSlot($propertyItem->default);
            }
        } elseif ($node instanceof Static_) {
            foreach ($node->vars as $staticVar) {
                $staticVar->default = $this->refactorNullableSlot($staticVar->default);
            }
        } elseif ($node instanceof Ternary) {
            $node->cond = $this->refactorSlot($node->cond);
            $node->if = $this->refactorNullableSlot($node->if);
            $node->else = $this->refactorSlot($node->else);
        } elseif ($node instanceof Match_) {
            foreach ($node->arms as $matchArm) {
                if ($matchArm->conds !== null) {
                    $matchArm->conds = array_map(\Closure::fromCallable([$this, 'refactorSlot']), $matchArm->conds);
                }
                $matchArm->body = $this->refactorSlot($matchArm->body);
            }
        } elseif ($node instanceof Echo_) {
            foreach ($node->exprs as $key => $expr) {
                $node->exprs[$key] = $this->refactorSlot($expr);
            }
        } else {
            // Assign, AssignConcat, AssignCoalesce, Print_, ArrowFunction
            $node->expr = $this->refactorSlot($node->expr);
        }
        return $this->hasChanged ? $node : null;
    }
    private function refactorString(String_ $string): ?Expr
    {
        if ($this->shouldSkipString($string)) {
            return null;
        }
        if (strpos($string->value, '::') !== \false) {
            return $this->refactorMethodReference($string);
        }
        // remove leading slash
        $classLikeName = ltrim($string->value, '\\');
        if ($classLikeName === '') {
            return null;
        }
        if ($this->shouldSkip($classLikeName)) {
            return null;
        }
        return $this->createClassConstFetch($string, $classLikeName);
    }
    /**
     * A string where a concat reads the same: its parent binds looser than "."
     */
    private function refactorSlot(Expr $expr): Expr
    {
        // a qualified class name needs a backslash
        if (!$expr instanceof String_ || strpos($expr->value, '\\') === \false) {
            return $expr;
        }
        $newExpr = $this->refactorString($expr);
        if (!$newExpr instanceof Expr && !$this->shouldSkipString($expr) && preg_match(self::METHOD_REFERENCE_START_REGEX, $expr->value) !== 1) {
            $newExpr = $this->createEmbeddedClassConcat($expr);
        }
        if (!$newExpr instanceof Expr) {
            return $expr;
        }
        $this->hasChanged = \true;
        return $newExpr;
    }
    private function refactorNullableSlot(?Expr $expr): ?Expr
    {
        if (!$expr instanceof Expr) {
            return null;
        }
        return $this->refactorSlot($expr);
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
        // cheap check before reflection, which is slow on a missing class
        if (preg_match(self::CLASS_NAME_REGEX, $classLikeName) !== 1) {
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
        if (!$concat->left instanceof String_ || $this->shouldSkipString($concat->left)) {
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
     * 'The "App\SomeClass" failed' => 'The "' . \App\SomeClass::class . '" failed'
     */
    private function createEmbeddedClassConcat(String_ $string): ?Expr
    {
        // a qualified class name needs a backslash
        if (strpos($string->value, '\\') === \false) {
            return null;
        }
        if (!$this->isPlainQuoted($string)) {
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
    /**
     * Single-quoted, or double-quoted without "$" and escapes other than "\\"; heredoc and nowdoc are left out
     */
    private function isPlainQuoted(String_ $string): bool
    {
        $kind = $string->getAttribute(AttributeKey::KIND);
        if ($kind === null || $kind === String_::KIND_SINGLE_QUOTED) {
            return \true;
        }
        if ($kind !== String_::KIND_DOUBLE_QUOTED) {
            return \false;
        }
        $rawValue = (string) $string->getAttribute(AttributeKey::RAW_VALUE);
        if (strpos($rawValue, '$') !== \false) {
            return \false;
        }
        return strpos(str_replace('\\\\', '', $rawValue), '\\') === \false;
    }
    private function createClassConstFetch(String_ $string, string $className): ClassConstFetch
    {
        $class = $this->isSelfClassName($string, $className) ? new Name(ObjectReference::SELF) : new FullyQualified($className);
        return new ClassConstFetch($class, 'class');
    }
    private function shouldSkipString(String_ $string): bool
    {
        // the text is the key of its translation, so it must stay one literal string
        if ($string->getAttribute(AttributeKey::IS_TRANSLATED_TEXT, \false)) {
            return \true;
        }
        if (!$string->getAttribute(AttributeKey::IS_ARG_VALUE, \false)) {
            return \false;
        }
        $funcCallName = $string->getAttribute(AttributeKey::FROM_FUNC_CALL_NAME);
        return $funcCallName === 'is_a';
    }
}
