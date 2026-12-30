<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony52\Rector\Attribute;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Symfony\Tests\Symfony52\Rector\Attribute\IpVersionToConstantRector\IpVersionToConstantRectorTest
 */
final class IpVersionToConstantRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @var string
     */
    private const IP_CLASS = 'Symfony\Component\Validator\Constraints\Ip';
    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/validator', '>=5.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace the version string in #[Ip] attribute with the matching Ip constant', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints as Assert;

final class SomeClass
{
    #[Assert\Ip(version: 'all')]
    public $ip;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints as Assert;

final class SomeClass
{
    #[Assert\Ip(version: Assert\Ip::ALL)]
    public $ip;
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Attribute::class];
    }
    /**
     * @param Attribute $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isName($node->name, self::IP_CLASS)) {
            return null;
        }
        foreach ($node->args as $arg) {
            if (!$arg instanceof Arg || !$arg->name instanceof Identifier || !$this->isName($arg->name, 'version')) {
                continue;
            }
            if (!$arg->value instanceof String_) {
                return null;
            }
            $constantName = $this->resolveConstantNamesByValue()[$arg->value->value] ?? null;
            if ($constantName === null) {
                return null;
            }
            $arg->value = $this->nodeFactory->createClassConstFetch(self::IP_CLASS, $constantName);
            return $node;
        }
        return null;
    }
    /**
     * The versions of the installed Ip class, e.g. '4_public' => 'V4_ONLY_PUBLIC'
     *
     * @return array<string, string>
     */
    private function resolveConstantNamesByValue(): array
    {
        if (!$this->reflectionProvider->hasClass(self::IP_CLASS)) {
            return [];
        }
        $classReflection = $this->reflectionProvider->getClass(self::IP_CLASS);
        $constantNamesByValue = [];
        foreach ($classReflection->getNativeReflection()->getConstants() as $constantName => $constantValue) {
            // error codes are not versions
            if (!is_string($constantValue) || substr_compare($constantName, '_ERROR', -strlen('_ERROR')) === 0) {
                continue;
            }
            // keep the first name, as later ones are BC aliases, e.g. V4_NO_PRIV of V4_NO_PRIVATE
            $constantNamesByValue[$constantValue] ??= $constantName;
        }
        return $constantNamesByValue;
    }
}
