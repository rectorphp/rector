<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * Only getters that return the property as is; getPath(), getLocalizedPaths() and getEnv() transform it.
 *
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#routing
 * @see \Rector\Symfony\Tests\Symfony80\Rector\MethodCall\RouteAttributeGetterToPropertyRector\RouteAttributeGetterToPropertyRectorTest
 */
final class RouteAttributeGetterToPropertyRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var array<string, string>
     */
    private const PROPERTY_BY_GETTER = ['getHost' => 'host', 'getName' => 'name', 'getRequirements' => 'requirements', 'getOptions' => 'options', 'getDefaults' => 'defaults', 'getSchemes' => 'schemes', 'getMethods' => 'methods', 'getCondition' => 'condition', 'getPriority' => 'priority', 'getAliases' => 'aliases'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/routing', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated Route attribute getters with public properties', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Routing\Attribute\Route;

function run(Route $route)
{
    return $route->getName();
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Routing\Attribute\Route;

function run(Route $route)
{
    return $route->name;
}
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
    public function refactor(Node $node): ?PropertyFetch
    {
        if ($node->args !== []) {
            return null;
        }
        $methodName = $this->getName($node->name);
        if ($methodName === null || !isset(self::PROPERTY_BY_GETTER[$methodName])) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Symfony\Component\Routing\Attribute\Route'))) {
            return null;
        }
        return new PropertyFetch($node->var, self::PROPERTY_BY_GETTER[$methodName]);
    }
}
