<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony73\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\VarLikeIdentifier;
use PhpParser\NodeVisitor;
use PHPStan\Type\ObjectType;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Enum\SymfonyClass;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Symfony\Tests\Symfony73\Rector\Class_\AuthorizationCheckerToAccessDecisionManagerInVoterRector\AuthorizationCheckerToAccessDecisionManagerInVoterRectorTest
 */
final class AuthorizationCheckerToAccessDecisionManagerInVoterRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var string
     */
    private const AUTHORIZATION_CHECKER_PROPERTY = 'authorizationChecker';
    /**
     * @var string
     */
    private const ACCESS_DECISION_MANAGER_PROPERTY = 'accessDecisionManager';
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/security-core', '>=7.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replaces AuthorizationCheckerInterface with AccessDecisionManagerInterface inside Symfony Voters', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

final class AuthorizationCheckerVoter extends Voter
{
    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker
    ) {}

    protected function voteOnAttribute(string $attribute, $subject, TokenInterface $token): bool
    {
        return $this->authorizationChecker->isGranted('ROLE_ADMIN', $subject);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

final class AuthorizationCheckerVoter extends Voter
{
    public function __construct(
        private AccessDecisionManagerInterface $accessDecisionManager
    ) {}

    protected function voteOnAttribute(string $attribute, $subject, TokenInterface $token): bool
    {
        return $this->accessDecisionManager->decide($token, ['ROLE_ADMIN'], $subject);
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
    public function refactor(Node $node): ?Node
    {
        if ($node->extends === null || !$this->isName($node->extends, SymfonyClass::VOTER_CLASS)) {
            return null;
        }
        // isGranted(...) closure cannot be turned into decide(), as args differ
        $voteMethod = $node->getMethod('voteOnAttribute');
        if ($voteMethod instanceof ClassMethod && $this->betterNodeFinder->findFirst($voteMethod, fn(Node $subNode): bool => $subNode instanceof MethodCall && $subNode->isPartialFunctionApplication() && $this->isName($subNode->name, 'isGranted')) instanceof Node) {
            return null;
        }
        $objectType = new ObjectType(SymfonyClass::AUTHORIZATION_CHECKER);
        if ($this->hasUnsupportedAuthorizationCheckerUse($node, $objectType)) {
            return null;
        }
        $hasChanged = \false;
        $renamedProperties = [];
        // 1) Regular properties
        foreach ($node->getProperties() as $property) {
            if (!$this->isObjectType($property, $objectType)) {
                continue;
            }
            $property->type = new FullyQualified(SymfonyClass::ACCESS_DECISION_MANAGER_INTERFACE);
            foreach ($property->props as $prop) {
                if ($this->getName($prop) === self::AUTHORIZATION_CHECKER_PROPERTY) {
                    $prop->name = new VarLikeIdentifier(self::ACCESS_DECISION_MANAGER_PROPERTY);
                    $renamedProperties[self::AUTHORIZATION_CHECKER_PROPERTY] = self::ACCESS_DECISION_MANAGER_PROPERTY;
                }
            }
            $hasChanged = \true;
        }
        // 2) Promoted properties (constructor)
        $constructor = $node->getMethod('__construct');
        if ($constructor instanceof ClassMethod) {
            $isParamRenamed = \false;
            foreach ($constructor->params as $param) {
                if ($param->type === null || !$this->isName($param->type, SymfonyClass::AUTHORIZATION_CHECKER)) {
                    continue;
                }
                $param->type = new FullyQualified(SymfonyClass::ACCESS_DECISION_MANAGER_INTERFACE);
                if ($param->var instanceof Variable && $this->getName($param->var) === self::AUTHORIZATION_CHECKER_PROPERTY) {
                    $param->var->name = self::ACCESS_DECISION_MANAGER_PROPERTY;
                    $renamedProperties[self::AUTHORIZATION_CHECKER_PROPERTY] = self::ACCESS_DECISION_MANAGER_PROPERTY;
                    $isParamRenamed = \true;
                }
                $hasChanged = \true;
            }
            // keep constructor body in sync with renamed param and property
            if ($renamedProperties !== []) {
                $this->traverseNodesWithCallable((array) $constructor->stmts, function (Node $subNode) use ($isParamRenamed): ?Node {
                    if ($isParamRenamed && $subNode instanceof Variable && $this->isName($subNode, self::AUTHORIZATION_CHECKER_PROPERTY)) {
                        $subNode->name = self::ACCESS_DECISION_MANAGER_PROPERTY;
                        return $subNode;
                    }
                    if ($subNode instanceof PropertyFetch && $this->isName($subNode->var, 'this') && $this->isName($subNode->name, self::AUTHORIZATION_CHECKER_PROPERTY)) {
                        $subNode->name = new Identifier(self::ACCESS_DECISION_MANAGER_PROPERTY);
                        return $subNode;
                    }
                    return null;
                });
            }
        }
        // 3) Replace isGranted() with decide()
        if ($voteMethod instanceof ClassMethod) {
            $this->traverseNodesWithCallable($voteMethod, function (Node $node) use (&$hasChanged, $voteMethod, $renamedProperties) {
                if ($node instanceof Class_ || $node instanceof Function_) {
                    return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
                }
                if (!$node instanceof MethodCall) {
                    return null;
                }
                if (!$this->isObjectType($node->var, new ObjectType(SymfonyClass::AUTHORIZATION_CHECKER))) {
                    return null;
                }
                if (!$node->var instanceof PropertyFetch) {
                    return null;
                }
                if (!$this->isName($node->name, 'isGranted')) {
                    return null;
                }
                $propertyName = $this->getName($node->var->name);
                if ($propertyName === null || !isset($renamedProperties[$propertyName])) {
                    return null;
                }
                $node->var->name = new Identifier($renamedProperties[$propertyName]);
                $node->name = new Identifier('decide');
                $tokenVariable = $voteMethod->params[2]->var ?? null;
                if (!$tokenVariable instanceof Variable) {
                    return null;
                }
                $attributeArg = $node->args[0] ?? null;
                if (!$attributeArg instanceof Arg) {
                    return null;
                }
                $attributeExpr = $attributeArg->value;
                $args = [new Arg($tokenVariable), new Arg(new Array_([new ArrayItem($attributeExpr)]))];
                $subjectArg = $node->args[1] ?? null;
                if ($subjectArg instanceof Arg) {
                    $args[] = new Arg($subjectArg->value);
                }
                $node->args = $args;
                $hasChanged = \true;
                return $node;
            });
        }
        return $hasChanged ? $node : null;
    }
    /**
     * Only the "authorizationChecker" property is renamed and only calls in voteOnAttribute() are changed
     */
    private function hasUnsupportedAuthorizationCheckerUse(Class_ $class, ObjectType $objectType): bool
    {
        foreach ($class->getProperties() as $property) {
            if (!$this->isObjectType($property, $objectType)) {
                continue;
            }
            foreach ($property->props as $prop) {
                if (!$this->isName($prop, self::AUTHORIZATION_CHECKER_PROPERTY)) {
                    return \true;
                }
            }
        }
        $constructor = $class->getMethod('__construct');
        if ($constructor instanceof ClassMethod) {
            foreach ($constructor->params as $param) {
                if (!$param->isPromoted() || !$param->type instanceof Node) {
                    continue;
                }
                if ($this->isName($param->type, SymfonyClass::AUTHORIZATION_CHECKER) && !$this->isName($param->var, self::AUTHORIZATION_CHECKER_PROPERTY)) {
                    return \true;
                }
            }
        }
        foreach ($class->getMethods() as $classMethod) {
            if ($this->isNames($classMethod, ['__construct', 'voteOnAttribute'])) {
                continue;
            }
            $propertyFetch = $this->betterNodeFinder->findFirst($classMethod, fn(Node $subNode): bool => $subNode instanceof PropertyFetch && $this->isName($subNode->var, 'this') && $this->isObjectType($subNode, $objectType));
            if ($propertyFetch instanceof PropertyFetch) {
                return \true;
            }
        }
        return \false;
    }
}
