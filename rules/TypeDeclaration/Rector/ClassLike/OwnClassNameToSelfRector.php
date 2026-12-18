<?php

declare (strict_types=1);
namespace Rector\TypeDeclaration\Rector\ClassLike;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\NodeVisitor;
use Rector\Enum\ObjectReference;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\TypeDeclaration\Rector\ClassLike\OwnClassNameToSelfRector\OwnClassNameToSelfRectorTest
 */
final class OwnClassNameToSelfRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change current class name in `new`, `instanceof`, constant, static property and static call to `self`', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public const NAME = 'name';

    public function equals(object $other): bool
    {
        return $other instanceof SomeClass && $other->name === SomeClass::NAME;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public const NAME = 'name';

    public function equals(object $other): bool
    {
        return $other instanceof self && $other->name === self::NAME;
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
        return [Class_::class, Interface_::class, Enum_::class];
    }
    /**
     * @param Class_|Interface_|Enum_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof Class_ && $node->isAnonymous()) {
            return null;
        }
        $className = $this->getName($node);
        if ($className === null) {
            return null;
        }
        // "self::call()" forwards late static binding, "SomeClass::call()" does not
        $isStaticCallSafe = $node instanceof Enum_ || $node instanceof Class_ && $node->isFinal();
        $hasChanged = \false;
        $this->traverseNodesWithCallable($node->stmts, function (Node $subNode) use ($className, $isStaticCallSafe, &$hasChanged): ?int {
            // "self" can be rebound in closures, and means another class or nothing in the others
            if ($subNode instanceof Closure || $subNode instanceof ArrowFunction || $subNode instanceof ClassLike || $subNode instanceof Function_) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if ($subNode instanceof StaticCall && !$isStaticCallSafe) {
                return null;
            }
            if (($subNode instanceof New_ || $subNode instanceof Instanceof_ || $subNode instanceof ClassConstFetch || $subNode instanceof StaticPropertyFetch || $subNode instanceof StaticCall) && $subNode->class instanceof Name && $this->isOwnClassName($subNode->class, $className)) {
                $subNode->class = new Name(ObjectReference::SELF);
                $hasChanged = \true;
            }
            return null;
        });
        return $hasChanged ? $node : null;
    }
    private function isOwnClassName(Name $name, string $className): bool
    {
        return strtolower($this->getName($name)) === strtolower($className);
    }
}
