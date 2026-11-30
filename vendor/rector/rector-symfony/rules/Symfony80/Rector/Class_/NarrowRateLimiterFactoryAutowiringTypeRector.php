<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Symfony82\NodeAnalyzer\AutowiredParamUsageAnalyzer;
use Rector\ValueObject\MethodName;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#frameworkbundle
 * @see \Rector\Symfony\Tests\Symfony80\Rector\Class_\NarrowRateLimiterFactoryAutowiringTypeRector\NarrowRateLimiterFactoryAutowiringTypeRectorTest
 */
final class NarrowRateLimiterFactoryAutowiringTypeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private AutowiredParamUsageAnalyzer $autowiredParamUsageAnalyzer;
    /**
     * @var string
     */
    private const DEPRECATED_TYPE = 'Symfony\Component\RateLimiter\RateLimiterFactory';
    /**
     * @var string
     */
    private const NEW_TYPE = 'Symfony\Component\RateLimiter\RateLimiterFactoryInterface';
    public function __construct(AutowiredParamUsageAnalyzer $autowiredParamUsageAnalyzer)
    {
        $this->autowiredParamUsageAnalyzer = $autowiredParamUsageAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/rate-limiter', '>=7.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change removed autowired RateLimiterFactory to RateLimiterFactoryInterface, if only create() is called on it', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\RateLimiter\RateLimiterFactory;

final class SomeService
{
    public function __construct(
        private RateLimiterFactory $anonymousApiLimiter
    ) {
    }

    public function run(string $ip): void
    {
        $this->anonymousApiLimiter->create($ip)->consume();
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class SomeService
{
    public function __construct(
        private RateLimiterFactoryInterface $anonymousApiLimiter
    ) {
    }

    public function run(string $ip): void
    {
        $this->anonymousApiLimiter->create($ip)->consume();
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
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Class_
    {
        $constructClassMethod = $node->getMethod(MethodName::CONSTRUCT);
        if (!$constructClassMethod instanceof ClassMethod) {
            return null;
        }
        $hasChanged = \false;
        foreach ($constructClassMethod->params as $param) {
            if (!$param->type instanceof Name || !$this->isName($param->type, self::DEPRECATED_TYPE)) {
                continue;
            }
            if (!$this->autowiredParamUsageAnalyzer->isOnlyCalledWith($node, $constructClassMethod, $param, ['create'])) {
                continue;
            }
            $param->type = new FullyQualified(self::NEW_TYPE);
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
}
