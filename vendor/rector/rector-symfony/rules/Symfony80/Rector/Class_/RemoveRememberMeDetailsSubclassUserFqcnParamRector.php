<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Symfony80\NodeAnalyzer\RememberMeDetailsConstructorAnalyzer;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/7.4/UPGRADE-7.4.md#security
 * @see \Rector\Symfony\Tests\Symfony80\Rector\Class_\RemoveRememberMeDetailsSubclassUserFqcnParamRector\RemoveRememberMeDetailsSubclassUserFqcnParamRectorTest
 */
final class RemoveRememberMeDetailsSubclassUserFqcnParamRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private RememberMeDetailsConstructorAnalyzer $rememberMeDetailsConstructorAnalyzer;
    public function __construct(RememberMeDetailsConstructorAnalyzer $rememberMeDetailsConstructorAnalyzer)
    {
        $this->rememberMeDetailsConstructorAnalyzer = $rememberMeDetailsConstructorAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/security-http', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated user FQCN first parameter from RememberMeDetails subclass constructor', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

final class CustomRememberMeDetails extends RememberMeDetails
{
    public function __construct(string $userFqcn, string $userIdentifier, int $expires, string $value)
    {
        parent::__construct($userFqcn, $userIdentifier, $expires, $value);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

final class CustomRememberMeDetails extends RememberMeDetails
{
    public function __construct(string $userIdentifier, int $expires, string $value)
    {
        parent::__construct($userIdentifier, $expires, $value);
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
        if (!$node->extends instanceof Name) {
            return null;
        }
        if (!$this->isObjectType($node, new ObjectType('Symfony\Component\Security\Http\RememberMe\RememberMeDetails'))) {
            return null;
        }
        $constructClassMethod = $node->getMethod('__construct');
        if (!$constructClassMethod instanceof ClassMethod) {
            return null;
        }
        $parentConstructStaticCall = $this->rememberMeDetailsConstructorAnalyzer->matchUserFqcnParentConstructStaticCall($constructClassMethod);
        if (!$parentConstructStaticCall instanceof StaticCall) {
            return null;
        }
        if ($parentConstructStaticCall->isPartialFunctionApplication()) {
            return null;
        }
        array_shift($constructClassMethod->params);
        $parentConstructStaticCall->args = array_slice($parentConstructStaticCall->args, 1, 3);
        return $node;
    }
}
