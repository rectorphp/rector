<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\NodeAnalyzer\FormAddMethodCallAnalyzer;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/7.1/UPGRADE-7.1.md#form
 * @see \Rector\Symfony\Tests\Symfony80\Rector\MethodCall\AddDefaultProtocolToUrlTypeRector\AddDefaultProtocolToUrlTypeRectorTest
 */
final class AddDefaultProtocolToUrlTypeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private FormAddMethodCallAnalyzer $formAddMethodCallAnalyzer;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @var string
     */
    private const URL_TYPE_CLASS = 'Symfony\Component\Form\Extension\Core\Type\UrlType';
    /**
     * @var string
     */
    private const DEFAULT_PROTOCOL = 'default_protocol';
    public function __construct(FormAddMethodCallAnalyzer $formAddMethodCallAnalyzer, ValueResolver $valueResolver)
    {
        $this->formAddMethodCallAnalyzer = $formAddMethodCallAnalyzer;
        $this->valueResolver = $valueResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/form', '>=7.1');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add explicit "default_protocol" => "http" option to UrlType, to keep the current behavior once the default changes to null', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;

function build(FormBuilderInterface $builder)
{
    $builder->add('website', UrlType::class, [
        'required' => false,
    ]);
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;

function build(FormBuilderInterface $builder)
{
    $builder->add('website', UrlType::class, [
        'required' => false,
        'default_protocol' => 'http',
    ]);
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
    public function refactor(Node $node): ?Node
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (!$this->formAddMethodCallAnalyzer->isMatching($node)) {
            return null;
        }
        foreach ($node->getArgs() as $arg) {
            if ($arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }
        }
        $typeExpr = $node->getArgs()[1]->value;
        if (!$typeExpr instanceof ClassConstFetch || !$this->isName($typeExpr->class, self::URL_TYPE_CLASS)) {
            return null;
        }
        $defaultProtocolItem = new ArrayItem(new String_('http'), new String_(self::DEFAULT_PROTOCOL));
        $optionsArg = $node->getArgs()[2] ?? null;
        if (!$optionsArg instanceof Arg) {
            $node->args[] = new Arg(new Array_([$defaultProtocolItem]));
            return $node;
        }
        if (!$optionsArg->value instanceof Array_) {
            return null;
        }
        foreach ($optionsArg->value->items as $item) {
            if ($item->unpack || !$item->key instanceof Expr) {
                return null;
            }
            if ($this->valueResolver->isValue($item->key, self::DEFAULT_PROTOCOL)) {
                return null;
            }
        }
        $optionsArg->value->items[] = $defaultProtocolItem;
        if ($optionsArg->value->getStartLine() !== $optionsArg->value->getEndLine()) {
            $optionsArg->value->setAttribute(AttributeKey::NEWLINED_ARRAY_PRINT, \true);
            $optionsArg->value->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        }
        return $node;
    }
}
