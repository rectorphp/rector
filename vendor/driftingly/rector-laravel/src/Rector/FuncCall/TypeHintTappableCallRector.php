<?php

namespace RectorLaravel\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\TypeComparator\TypeComparator;
use Rector\PHPStanStaticTypeMapper\Enum\TypeKind;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\StaticTypeMapper\StaticTypeMapper;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\FuncCall\TypeHintTappableCallRector\TypeHintTappableCallRectorTest;
/**
 * @see TypeHintTappableCallRectorTest
 */
final class TypeHintTappableCallRector extends AbstractRector
{
    /**
     * @readonly
     */
    private TypeComparator $typeComparator;
    /**
     * @readonly
     */
    private StaticTypeMapper $staticTypeMapper;
    /**
     * @var string
     */
    private const TAPPABLE_TRAIT = 'Illuminate\Support\Traits\Tappable';
    public function __construct(TypeComparator $typeComparator, StaticTypeMapper $staticTypeMapper)
    {
        $this->typeComparator = $typeComparator;
        $this->staticTypeMapper = $staticTypeMapper;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Automatically type hints your tappable closures', [new CodeSample(<<<'CODE_SAMPLE'
tap($collection, function ($collection) {}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
tap($collection, function (Collection $collection) {}
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
(new Collection)->tap(function ($collection) {}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
(new Collection)->tap(function (Collection $collection) {}
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [MethodCall::class, FuncCall::class];
    }
    /**
     * @param  MethodCall|FuncCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isTapCall($node)) {
            return null;
        }
        if ($node->isFirstClassCallable()) {
            return null;
        }
        if ($node instanceof MethodCall && $node->getArgs() !== []) {
            return $this->refactorMethodCall($node);
        }
        if (count($node->getArgs()) < 2 || !$node->getArgs()[1]->value instanceof Closure) {
            return null;
        }
        $closure = $node->getArgs()[1]->value;
        if ($closure->getParams() === []) {
            return null;
        }
        if (!$this->refactorParameter($closure->getParams()[0], $node->getArgs()[0]->value)) {
            return null;
        }
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall $node
     */
    private function isTapCall($node): bool
    {
        if ($node instanceof MethodCall) {
            return $node->name instanceof Identifier && $this->isName($node->name, 'tap');
        }
        // the resolved function name, so $tap() and a namespaced tap() function do not match
        return $this->isName($node, 'tap');
    }
    private function refactorParameter(Param $param, Node $node): bool
    {
        $nodePhpStanType = $this->nodeTypeResolver->getType($node);
        // nothing known about the value, keep the parameter as it is
        if ($nodePhpStanType instanceof MixedType) {
            return \false;
        }
        // already set → no change
        if ($param->type instanceof Node) {
            $currentParamType = $this->staticTypeMapper->mapPhpParserNodePHPStanType($param->type);
            if ($this->typeComparator->areTypesEqual($currentParamType, $nodePhpStanType)) {
                return \false;
            }
        }
        $paramTypeNode = $this->staticTypeMapper->mapPHPStanTypeToPhpParserNode($nodePhpStanType, TypeKind::PARAM);
        $param->type = $paramTypeNode;
        return \true;
    }
    private function refactorMethodCall(MethodCall $methodCall): ?MethodCall
    {
        if (!$this->isTappableCall($methodCall)) {
            return null;
        }
        if (!$methodCall->getArgs()[0]->value instanceof Closure) {
            return null;
        }
        $closure = $methodCall->getArgs()[0]->value;
        if ($closure->getParams() === []) {
            return null;
        }
        if (!$this->refactorParameter($closure->getParams()[0], $methodCall->var)) {
            return null;
        }
        return $methodCall;
    }
    private function isTappableCall(MethodCall $methodCall): bool
    {
        return $this->isObjectType($methodCall->var, new ObjectType(self::TAPPABLE_TRAIT));
    }
}
