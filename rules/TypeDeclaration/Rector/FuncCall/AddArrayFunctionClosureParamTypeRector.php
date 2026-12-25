<?php

declare (strict_types=1);
namespace Rector\TypeDeclaration\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use Rector\PHPStanStaticTypeMapper\Enum\TypeKind;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\StaticTypeMapper\StaticTypeMapper;
use Rector\TypeDeclaration\Enum\NativeFuncCallPositions;
use Rector\TypeDeclaration\NodeAnalyzer\CastedParamAnalyzer;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\TypeDeclaration\Rector\FuncCall\AddArrayFunctionClosureParamTypeRector\AddArrayFunctionClosureParamTypeRectorTest
 */
final class AddArrayFunctionClosureParamTypeRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private StaticTypeMapper $staticTypeMapper;
    /**
     * @readonly
     */
    private CastedParamAnalyzer $castedParamAnalyzer;
    public function __construct(StaticTypeMapper $staticTypeMapper, CastedParamAnalyzer $castedParamAnalyzer)
    {
        $this->staticTypeMapper = $staticTypeMapper;
        $this->castedParamAnalyzer = $castedParamAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add array_filter()/array_map() function closure param type, based on passed iterable', [new CodeSample(<<<'CODE_SAMPLE'
$items = [1, 2, 3];
$result = array_filter($items, fn ($item) => $item > 1);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$items = [1, 2, 3];
$result = array_filter($items, fn (int $item) => $item > 1);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [FuncCall::class];
    }
    /**
     * @param FuncCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (count($node->getRawArgs()) !== 2) {
            return null;
        }
        $hasChanged = \false;
        foreach (NativeFuncCallPositions::ARRAY_AND_CALLBACK_POSITIONS as $functionName => $positions) {
            if (!$this->isName($node, $functionName)) {
                continue;
            }
            $arrayPosition = $positions['array'];
            $callbackPosition = $positions['callback'];
            $callbackArg = $node->getArg('callback', $callbackPosition);
            if (!$callbackArg instanceof Arg) {
                continue;
            }
            $callbackArgExpr = $callbackArg->value;
            if (!$callbackArgExpr instanceof ArrowFunction && !$callbackArgExpr instanceof Closure) {
                continue;
            }
            if (count($callbackArgExpr->getParams()) !== 1) {
                continue;
            }
            $arrowFunction = $callbackArgExpr;
            $arrowFunctionParam = $arrowFunction->getParams()[0];
            // param is known already
            if ($arrowFunctionParam->type instanceof Node) {
                continue;
            }
            $arrayArg = $node->getArg('array', $arrayPosition);
            if (!$arrayArg instanceof Arg) {
                continue;
            }
            $passedExprType = $this->getType($arrayArg->value);
            $singlePassedExprType = $this->resolveArrayItemType($passedExprType);
            if (!$singlePassedExprType instanceof Type) {
                continue;
            }
            if ($singlePassedExprType instanceof MixedType) {
                continue;
            }
            if ($this->castedParamAnalyzer->isCastedToType($arrowFunctionParam, $arrowFunction, $singlePassedExprType)) {
                continue;
            }
            $paramType = $this->staticTypeMapper->mapPHPStanTypeToPhpParserNode($singlePassedExprType, TypeKind::PARAM);
            if (!$paramType instanceof Node) {
                continue;
            }
            $hasChanged = \true;
            $arrowFunctionParam->type = $paramType;
        }
        if ($hasChanged === \false) {
            return null;
        }
        return $node;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_70;
    }
    private function resolveArrayItemType(Type $mainType): ?Type
    {
        if (!$mainType->isArray()->yes()) {
            return null;
        }
        return $mainType->getIterableValueType();
    }
}
