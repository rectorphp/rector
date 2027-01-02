<?php

declare (strict_types=1);
namespace Rector\Php80\Rector\Class_;

use RectorPrefix202701\Nette\Utils\Strings;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Use_;
use PHPStan\PhpDocParser\Ast\Node as DocNode;
use PHPStan\PhpDocParser\Ast\NodeTraverser;
use PHPStan\PhpDocParser\Ast\PhpDoc\GenericTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocChildNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTextNode;
use PHPStan\Reflection\ReflectionProvider;
use Rector\BetterPhpDocParser\PhpDoc\DoctrineAnnotationTagValueNode;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfo;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\BetterPhpDocParser\PhpDocManipulator\PhpDocTagRemover;
use Rector\BetterPhpDocParser\ValueObject\PhpDocAttributeKey;
use Rector\BetterPhpDocParser\ValueObject\StartAndEnd;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\Exception\Configuration\InvalidConfigurationException;
use Rector\Naming\Naming\UseImportsResolver;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Php80\NodeAnalyzer\PhpAttributeAnalyzer;
use Rector\Php80\NodeFactory\AttrGroupsFactory;
use Rector\Php80\NodeManipulator\AttributeGroupNamedArgumentManipulator;
use Rector\Php80\ValueObject\AnnotationToAttribute;
use Rector\Php80\ValueObject\AttributeValueAndDocComment;
use Rector\Php80\ValueObject\DoctrineTagAndAnnotationToAttribute;
use Rector\PhpAttribute\NodeFactory\PhpAttributeGroupFactory;
use Rector\PhpDocParser\PhpDocParser\PhpDocNodeVisitor\CallablePhpDocNodeVisitor;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\ConfiguredCodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Util\StringUtils;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use RectorPrefix202701\Webmozart\Assert\Assert;
/**
 * @see \Rector\Tests\Php80\Rector\Class_\AnnotationToAttributeRector\AnnotationToAttributeRectorTest
 * @see \Rector\Tests\Php80\Rector\Class_\AnnotationToAttributeRector\Php81NestedAttributesRectorTest
 * @see \Rector\Tests\Php80\Rector\Class_\AnnotationToAttributeRector\MultipleCallAnnotationToAttributeRectorTest
 */
final class AnnotationToAttributeRector extends AbstractRector implements ConfigurableRectorInterface, MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private PhpAttributeGroupFactory $phpAttributeGroupFactory;
    /**
     * @readonly
     */
    private AttrGroupsFactory $attrGroupsFactory;
    /**
     * @readonly
     */
    private PhpDocTagRemover $phpDocTagRemover;
    /**
     * @readonly
     */
    private AttributeGroupNamedArgumentManipulator $attributeGroupNamedArgumentManipulator;
    /**
     * @readonly
     */
    private UseImportsResolver $useImportsResolver;
    /**
     * @readonly
     */
    private PhpAttributeAnalyzer $phpAttributeAnalyzer;
    /**
     * @readonly
     */
    private DocBlockUpdater $docBlockUpdater;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private \Rector\Php80\Rector\Class_\AttributeValueResolver $attributeValueResolver;
    /**
     * Any unicode letter, to tell a real doc comment apart from leftover annotation syntax
     * @var string
     */
    private const LETTER_REGEX = '#\p{L}#u';
    /**
     * New lines with the leading "*" of a docblock
     * @var string
     */
    private const DOCBLOCK_NEW_LINES_REGEX = '#(\R\h*\*\h?)+#';
    /**
     * @var AnnotationToAttribute[]
     */
    private array $annotationsToAttributes = [];
    /**
     * @var array<string, AnnotationToAttribute[]>
     */
    private array $annotationsToAttributesByTag = [];
    private bool $hasValueAsAttributeArgument = \false;
    public function __construct(PhpAttributeGroupFactory $phpAttributeGroupFactory, AttrGroupsFactory $attrGroupsFactory, PhpDocTagRemover $phpDocTagRemover, AttributeGroupNamedArgumentManipulator $attributeGroupNamedArgumentManipulator, UseImportsResolver $useImportsResolver, PhpAttributeAnalyzer $phpAttributeAnalyzer, DocBlockUpdater $docBlockUpdater, PhpDocInfoFactory $phpDocInfoFactory, ReflectionProvider $reflectionProvider, \Rector\Php80\Rector\Class_\AttributeValueResolver $attributeValueResolver)
    {
        $this->phpAttributeGroupFactory = $phpAttributeGroupFactory;
        $this->attrGroupsFactory = $attrGroupsFactory;
        $this->phpDocTagRemover = $phpDocTagRemover;
        $this->attributeGroupNamedArgumentManipulator = $attributeGroupNamedArgumentManipulator;
        $this->useImportsResolver = $useImportsResolver;
        $this->phpAttributeAnalyzer = $phpAttributeAnalyzer;
        $this->docBlockUpdater = $docBlockUpdater;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->reflectionProvider = $reflectionProvider;
        $this->attributeValueResolver = $attributeValueResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change annotation to attribute', [new ConfiguredCodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Routing\Annotation\Route;

class SymfonyRoute
{
    /**
     * @Route("/path", name="action")
     */
    public function action()
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Routing\Annotation\Route;

class SymfonyRoute
{
    #[Route(path: '/path', name: 'action')]
    public function action()
    {
    }
}
CODE_SAMPLE
, [new AnnotationToAttribute('Symfony\Component\Routing\Annotation\Route')])]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Class_::class, Property::class, Param::class, ClassMethod::class, Function_::class, Closure::class, ArrowFunction::class, Interface_::class];
    }
    /**
     * @param Class_|Property|Param|ClassMethod|Function_|Closure|ArrowFunction|Interface_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($this->annotationsToAttributes === []) {
            throw new InvalidConfigurationException(sprintf('The "%s" rule requires configuration.', self::class));
        }
        // annotations converted to attributes only come from a docblock; skip nodes without one
        if (!$node->getDocComment() instanceof Doc) {
            return null;
        }
        $phpDocInfo = $this->phpDocInfoFactory->createFromNode($node);
        if (!$phpDocInfo instanceof PhpDocInfo) {
            return null;
        }
        if ($this->hasValueAsAttributeArgument) {
            $this->joinTagsOnSameLine($phpDocInfo);
        }
        $uses = $this->useImportsResolver->resolveBareUses();
        // 1. Doctrine annotation classes
        $annotationAttributeGroups = $this->processDoctrineAnnotationClasses($phpDocInfo, $uses);
        // 2. bare tags without annotation class, e.g. "@require"
        $genericAttributeGroups = $this->processGenericTags($phpDocInfo);
        $attributeGroups = array_merge($annotationAttributeGroups, $genericAttributeGroups);
        if ($attributeGroups === []) {
            return null;
        }
        // 3. Reprint docblock
        $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($node);
        $this->attributeGroupNamedArgumentManipulator->decorate($attributeGroups);
        $newAttributeGroups = array_filter($attributeGroups, fn(AttributeGroup $attributeGroup): bool => !$this->hasEqualAttribute($node, $attributeGroup->attrs[0]));
        $node->attrGroups = array_merge($node->attrGroups, $newAttributeGroups);
        return $node;
    }
    /**
     * @param mixed[] $configuration
     */
    public function configure(array $configuration): void
    {
        Assert::allIsAOf($configuration, AnnotationToAttribute::class);
        // skip attributes from "->withSkip(attributes: [...])", by attribute or annotation class
        $skipAttributes = SimpleParameterProvider::provideArrayParameter(Option::SKIP_ATTRIBUTES);
        $configuration = array_filter($configuration, static fn(AnnotationToAttribute $annotationToAttribute): bool => !in_array($annotationToAttribute->getAttributeClass(), $skipAttributes, \true) && !in_array($annotationToAttribute->getTag(), $skipAttributes, \true));
        $this->annotationsToAttributes = $this->resolveWithChangedAttributesClass($configuration);
        // bucket by lowercased tag for the generic-tag path
        $this->annotationsToAttributesByTag = [];
        foreach ($this->annotationsToAttributes as $annotationToAttribute) {
            $this->annotationsToAttributesByTag[strtolower($annotationToAttribute->getTag())][] = $annotationToAttribute;
        }
        $this->hasValueAsAttributeArgument = \false;
        foreach ($this->annotationsToAttributes as $annotationToAttribute) {
            if ($annotationToAttribute->getUseValueAsAttributeArgument()) {
                $this->hasValueAsAttributeArgument = \true;
                break;
            }
        }
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_80;
    }
    /**
     * The same attribute with the same arguments is already there, next to the annotation
     * @param ArrowFunction|Closure|Param|Class_|ClassMethod|Function_|Interface_|Property $node
     */
    private function hasEqualAttribute($node, Attribute $newAttribute): bool
    {
        // the new name can be a short one, not resolved yet
        $newAttributeClass = $newAttribute->name->getAttribute(AttributeKey::PHP_ATTRIBUTE_NAME) ?? $newAttribute->name->toString();
        foreach ($node->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attribute) {
                if (!$this->isName($attribute->name, $newAttributeClass)) {
                    continue;
                }
                // compare only arguments, the names are the same
                $comparedAttribute = new Attribute($newAttribute->name, $attribute->args);
                if ($this->nodeComparator->areNodesEqual($comparedAttribute, $newAttribute)) {
                    return \true;
                }
            }
        }
        return \false;
    }
    /**
     * @param AnnotationToAttribute[] $configuration
     * @return AnnotationToAttribute[] $configuration
     */
    private function resolveWithChangedAttributesClass(array $configuration): array
    {
        foreach ($configuration as $config) {
            /** @var AnnotationToAttribute $config */
            if ($config->getAttributeClass() !== $config->getTag()) {
                // add to make sure apply after use statement changed
                $configuration[] = new AnnotationToAttribute($config->getAttributeClass(), $config->getAttributeClass(), $config->getClassReferenceFields(), $config->getUseValueAsAttributeArgument());
            }
        }
        return $configuration;
    }
    /**
     * @return AttributeGroup[]
     */
    private function processGenericTags(PhpDocInfo $phpDocInfo): array
    {
        $attributeGroups = [];
        $phpDocNodeTraverser = new NodeTraverser([new CallablePhpDocNodeVisitor(function (DocNode $docNode) use (&$attributeGroups) {
            if (!$docNode instanceof PhpDocTagNode) {
                return null;
            }
            if (!$docNode->value instanceof GenericTagValueNode && !$docNode->value instanceof DoctrineAnnotationTagValueNode) {
                return null;
            }
            $annotationToAttribute = $this->matchGenericTag($docNode);
            if (!$annotationToAttribute instanceof AnnotationToAttribute) {
                return null;
            }
            $attributeValueAndDocComment = $this->attributeValueResolver->resolve($annotationToAttribute, $docNode);
            $attributeGroups[] = $this->phpAttributeGroupFactory->createFromSimpleTag($annotationToAttribute, $attributeValueAndDocComment instanceof AttributeValueAndDocComment ? $attributeValueAndDocComment->attributeValue : null);
            // keep partial original comment, if useful
            if ($attributeValueAndDocComment instanceof AttributeValueAndDocComment && $attributeValueAndDocComment->docComment) {
                return new PhpDocTextNode($attributeValueAndDocComment->docComment);
            }
            return NodeTraverser::REMOVE_NODE;
        })]);
        $phpDocNodeTraverser->traverse([$phpDocInfo->getPhpDocNode()]);
        return $attributeGroups;
    }
    private function matchGenericTag(PhpDocTagNode $phpDocTagNode): ?AnnotationToAttribute
    {
        $tag = trim($phpDocTagNode->name, '@');
        // not a basic one
        if (strpos($tag, '\\') !== \false) {
            return null;
        }
        foreach ($this->annotationsToAttributesByTag[strtolower($tag)] ?? [] as $annotationToAttribute) {
            // make sure the attribute class really exists to avoid error on early upgrade
            if ($this->reflectionProvider->hasClass($annotationToAttribute->getAttributeClass())) {
                return $annotationToAttribute;
            }
        }
        return null;
    }
    /**
     * The parser starts a new tag on every "@", even inside a value, e.g. "@BeforeScenario @database".
     * Put it back to the value of the tag it belongs to.
     */
    private function joinTagsOnSameLine(PhpDocInfo $phpDocInfo): void
    {
        $phpDocNode = $phpDocInfo->getPhpDocNode();
        $tokenIterator = $phpDocInfo->getTokenIterator();
        $valueTagNode = null;
        $valueStart = 0;
        $previousEnd = 0;
        foreach ($phpDocNode->children as $key => $phpDocChildNode) {
            $startAndEnd = $phpDocChildNode->getAttribute(PhpDocAttributeKey::START_AND_END);
            if (!$phpDocChildNode instanceof PhpDocTagNode || !$startAndEnd instanceof StartAndEnd) {
                $valueTagNode = null;
                continue;
            }
            if ($valueTagNode instanceof PhpDocTagNode && strpos($tokenIterator->getContentBetween($previousEnd, $startAndEnd->getStart()), "\n") === \false) {
                $value = $tokenIterator->getContentBetween($valueStart, $startAndEnd->getEnd());
                $valueTagNode->value = new GenericTagValueNode(trim(Strings::replace($value, self::DOCBLOCK_NEW_LINES_REGEX, "\n")));
                unset($phpDocNode->children[$key]);
            } else {
                $annotationToAttribute = $this->matchGenericTag($phpDocChildNode);
                $valueTagNode = (($nullsafeVariable1 = $annotationToAttribute) ? $nullsafeVariable1->getUseValueAsAttributeArgument() : null) === \true ? $phpDocChildNode : null;
                // the tag name is a single token
                $valueStart = $startAndEnd->getStart() + 1;
            }
            $previousEnd = $startAndEnd->getEnd();
        }
        $phpDocNode->children = array_values($phpDocNode->children);
    }
    /**
     * @param Use_[] $uses
     * @return AttributeGroup[]
     */
    private function processDoctrineAnnotationClasses(PhpDocInfo $phpDocInfo, array $uses): array
    {
        if ($phpDocInfo->getPhpDocNode()->children === []) {
            return [];
        }
        $doctrineTagAndAnnotationToAttributes = [];
        $doctrineTagValueNodes = [];
        foreach ($phpDocInfo->getPhpDocNode()->children as $phpDocChildNode) {
            if (!$phpDocChildNode instanceof PhpDocTagNode) {
                continue;
            }
            if (!$phpDocChildNode->value instanceof DoctrineAnnotationTagValueNode) {
                continue;
            }
            $doctrineTagValueNode = $phpDocChildNode->value;
            $annotationToAttribute = $this->matchAnnotationToAttribute($doctrineTagValueNode);
            if (!$annotationToAttribute instanceof AnnotationToAttribute) {
                continue;
            }
            if ($annotationToAttribute->getUseValueAsAttributeArgument()) {
                /* Will be processed by processGenericTags instead */
                continue;
            }
            if (!$this->isExistingAttributeClass($annotationToAttribute)) {
                continue;
            }
            $doctrineTagAndAnnotationToAttributes[] = new DoctrineTagAndAnnotationToAttribute($doctrineTagValueNode, $annotationToAttribute);
            $doctrineTagValueNodes[] = $doctrineTagValueNode;
        }
        $attributeGroups = $this->attrGroupsFactory->create($doctrineTagAndAnnotationToAttributes, $uses);
        if ($this->phpAttributeAnalyzer->hasRemoveArrayState($attributeGroups)) {
            return [];
        }
        $phpDocNode = $phpDocInfo->getPhpDocNode();
        foreach ($doctrineTagValueNodes as $doctrineTagValueNode) {
            // keep a doc comment that followed the annotation on the next line(s)
            $trailingComment = $this->resolveTrailingComment((string) $doctrineTagValueNode->getOriginalContent());
            if ($trailingComment === null) {
                $this->phpDocTagRemover->removeTagValueFromNode($phpDocInfo, $doctrineTagValueNode);
                continue;
            }
            foreach ($phpDocNode->children as $key => $phpDocChildNode) {
                if (!$phpDocChildNode instanceof PhpDocTagNode) {
                    continue;
                }
                if ($phpDocChildNode->value !== $doctrineTagValueNode) {
                    continue;
                }
                $phpDocNode->children[$key] = new PhpDocTextNode($trailingComment);
            }
        }
        return $attributeGroups;
    }
    /**
     * A doctrine annotation swallows the doc comment placed on the line(s) below it into its original content.
     * Split it back out, so it is not removed together with the converted annotation.
     */
    private function resolveTrailingComment(string $originalContent): ?string
    {
        if (strncmp($originalContent, '(', strlen('(')) !== 0) {
            return null;
        }
        $depth = 0;
        $inString = \false;
        $stringChar = '';
        $length = strlen($originalContent);
        for ($i = 0; $i < $length; ++$i) {
            $char = $originalContent[$i];
            if ($inString) {
                if ($char === '\\') {
                    // skip escaped char
                    ++$i;
                } elseif ($char === $stringChar) {
                    $inString = \false;
                }
                continue;
            }
            if ($char === '"' || $char === "'") {
                $inString = \true;
                $stringChar = $char;
                continue;
            }
            if ($char === '(') {
                ++$depth;
                continue;
            }
            if ($char === ')') {
                --$depth;
                if ($depth === 0) {
                    $trailingComment = trim((string) substr($originalContent, $i + 1));
                    // keep only a real doc comment, not leftover annotation syntax (e.g. a stray ")")
                    if (!StringUtils::isMatch($trailingComment, self::LETTER_REGEX)) {
                        return null;
                    }
                    return $trailingComment;
                }
            }
        }
        return null;
    }
    private function matchAnnotationToAttribute(DoctrineAnnotationTagValueNode $doctrineAnnotationTagValueNode): ?AnnotationToAttribute
    {
        foreach ($this->annotationsToAttributes as $annotationToAttribute) {
            if (!$doctrineAnnotationTagValueNode->hasClassName($annotationToAttribute->getTag())) {
                continue;
            }
            return $annotationToAttribute;
        }
        return null;
    }
    private function isExistingAttributeClass(AnnotationToAttribute $annotationToAttribute): bool
    {
        // make sure the attribute class really exists to avoid error on early upgrade
        if (!$this->reflectionProvider->hasClass($annotationToAttribute->getAttributeClass())) {
            return \false;
        }
        // make sure the class is marked as attribute
        $classReflection = $this->reflectionProvider->getClass($annotationToAttribute->getAttributeClass());
        return $classReflection->isAttributeClass();
    }
}
