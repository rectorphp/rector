<?php

declare (strict_types=1);
namespace Rector\BetterPhpDocParser\PhpDocInfo;

use RectorPrefix202612\Nette\Utils\Strings;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\Node;
use PHPStan\PhpDocParser\Ast\NodeTraverser;
use PHPStan\PhpDocParser\Ast\PhpDoc\ExtendsTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\GenericTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ImplementsTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\InvalidTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\MethodTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ParamTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocChildNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PropertyTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use Rector\BetterPhpDocParser\Annotation\AnnotationNaming;
use Rector\BetterPhpDocParser\PhpDoc\ArrayItemNode;
use Rector\BetterPhpDocParser\PhpDoc\DoctrineAnnotationTagValueNode;
use Rector\BetterPhpDocParser\PhpDoc\SpacelessPhpDocTagNode;
use Rector\BetterPhpDocParser\PhpDocNodeFinder\PhpDocNodeByTypeFinder;
use Rector\BetterPhpDocParser\ValueObject\PhpDocAttributeKey;
use Rector\Exception\ShouldNotHappenException;
use Rector\PhpDocParser\PhpDocParser\PhpDocNodeVisitor\CallablePhpDocNodeVisitor;
use Rector\StaticTypeMapper\Naming\NameScopeFactory;
use Rector\StaticTypeMapper\StaticTypeMapper;
use Rector\Validation\RectorAssert;
use WeakReference;
use RectorPrefix202612\Webmozart\Assert\InvalidArgumentException;
/**
 * @see \Rector\Tests\BetterPhpDocParser\PhpDocInfo\PhpDocInfo\PhpDocInfoTest
 */
final class PhpDocInfo
{
    /**
     * @readonly
     */
    private PhpDocNode $phpDocNode;
    /**
     * @readonly
     */
    private PhpDocNode $originalPhpDocNode;
    /**
     * @readonly
     */
    private TokenIterator $tokenIterator;
    /**
     * @readonly
     */
    private StaticTypeMapper $staticTypeMapper;
    /**
     * @readonly
     */
    private AnnotationNaming $annotationNaming;
    /**
     * @readonly
     */
    private PhpDocNodeByTypeFinder $phpDocNodeByTypeFinder;
    /**
     * @readonly
     */
    private NameScopeFactory $nameScopeFactory;
    /**
     * @see https://regex101.com/r/7GCrlj/2
     * @var string
     */
    private const INLINE_GENERIC_USES_CLASS_REFERENCE_REGEX = '#\{@(?:uses|used-by|see)\s+(?<class_name>[^}\s]+)#';
    /**
     * @var array<class-string<PhpDocTagValueNode>, string>
     */
    private const TAGS_TYPES_TO_NAMES = [ReturnTagValueNode::class => '@return', ParamTagValueNode::class => '@param', VarTagValueNode::class => '@var', MethodTagValueNode::class => '@method', PropertyTagValueNode::class => '@property', ExtendsTagValueNode::class => '@extends', ImplementsTagValueNode::class => '@implements'];
    private bool $isSingleLine = \false;
    /**
     * Weak, as the node holds this PhpDocInfo in its attribute. A strong reference would be a cycle,
     * that is never freed while the garbage collector is disabled, see bin/rector.php
     *
     * @var WeakReference<\PhpParser\Node>
     */
    private WeakReference $nodeReference;
    public function __construct(PhpDocNode $phpDocNode, PhpDocNode $originalPhpDocNode, TokenIterator $tokenIterator, StaticTypeMapper $staticTypeMapper, \PhpParser\Node $node, AnnotationNaming $annotationNaming, PhpDocNodeByTypeFinder $phpDocNodeByTypeFinder, NameScopeFactory $nameScopeFactory)
    {
        $this->phpDocNode = $phpDocNode;
        $this->originalPhpDocNode = $originalPhpDocNode;
        $this->tokenIterator = $tokenIterator;
        $this->staticTypeMapper = $staticTypeMapper;
        $this->annotationNaming = $annotationNaming;
        $this->phpDocNodeByTypeFinder = $phpDocNodeByTypeFinder;
        $this->nameScopeFactory = $nameScopeFactory;
        $this->nodeReference = WeakReference::create($node);
        if (!in_array(Lexer::TOKEN_PHPDOC_EOL, array_column($tokenIterator->getTokens(), Lexer::TYPE_OFFSET), \true)) {
            $this->isSingleLine = \true;
        }
    }
    /**
     * @api
     */
    public function addPhpDocTagNode(PhpDocChildNode $phpDocChildNode): void
    {
        $this->phpDocNode->children[] = $phpDocChildNode;
        // to give node more space
        $this->makeMultiLined();
    }
    public function getPhpDocNode(): PhpDocNode
    {
        return $this->phpDocNode;
    }
    public function getOriginalPhpDocNode(): PhpDocNode
    {
        return $this->originalPhpDocNode;
    }
    public function getTokenIterator(): TokenIterator
    {
        return $this->tokenIterator;
    }
    public function getVarTagValueNode(string $tagName = '@var'): ?VarTagValueNode
    {
        return $this->phpDocNode->getVarTagValues($tagName)[0] ?? null;
    }
    /**
     * @return array<PhpDocTagNode>
     */
    public function getTagsByName(string $name): array
    {
        // for simple tag names only
        if (strpos($name, '\\') !== \false) {
            return [];
        }
        $tags = $this->phpDocNode->getTags();
        $name = $this->annotationNaming->normalizeName($name);
        $tags = array_filter($tags, static fn(PhpDocTagNode $phpDocTagNode): bool => $phpDocTagNode->name === $name);
        return array_values($tags);
    }
    public function getParamType(string $name): Type
    {
        $paramTagValueNodes = $this->getParamTagValueByName($name);
        return $this->getTypeOrMixed($paramTagValueNodes);
    }
    /**
     * @return ParamTagValueNode[]
     */
    public function getParamTagValueNodes(): array
    {
        return $this->phpDocNode->getParamTagValues();
    }
    public function getVarType(string $tagName = '@var'): Type
    {
        return $this->getTypeOrMixed($this->getVarTagValueNode($tagName));
    }
    public function getReturnType(): Type
    {
        return $this->getTypeOrMixed($this->getReturnTagValue());
    }
    /**
     * @param class-string<Node> $type
     */
    public function hasByType(string $type): bool
    {
        return $this->phpDocNodeByTypeFinder->findByType($this->phpDocNode, $type) !== [];
    }
    /**
     * @param array<class-string<Node>> $types
     */
    public function hasByTypes(array $types): bool
    {
        $found = \false;
        foreach ($types as $type) {
            if ($this->hasByType($type)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * @param string[] $names
     */
    public function hasByNames(array $names): bool
    {
        $found = \false;
        foreach ($names as $name) {
            if ($this->hasByName($name)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    public function hasByName(string $name): bool
    {
        return (bool) $this->getTagsByName($name);
    }
    /**
     * @api
     */
    public function getByName(string $name): ?Node
    {
        return $this->getTagsByName($name)[0] ?? null;
    }
    /**
     * @param string[] $classes
     */
    public function getByAnnotationClasses(array $classes): ?DoctrineAnnotationTagValueNode
    {
        $doctrineAnnotationTagValueNodes = $this->phpDocNodeByTypeFinder->findDoctrineAnnotationsByClasses($this->phpDocNode, $classes);
        return $doctrineAnnotationTagValueNodes[0] ?? null;
    }
    /**
     * @api doctrine/symfony
     */
    public function getByAnnotationClass(string $class): ?DoctrineAnnotationTagValueNode
    {
        $doctrineAnnotationTagValueNodes = $this->phpDocNodeByTypeFinder->findDoctrineAnnotationsByClass($this->phpDocNode, $class);
        return $doctrineAnnotationTagValueNodes[0] ?? null;
    }
    public function hasByAnnotationClass(string $class): bool
    {
        return $this->findByAnnotationClass($class) !== [];
    }
    /**
     * @param string[] $annotationsClasses
     */
    public function hasByAnnotationClasses(array $annotationsClasses): bool
    {
        return $this->getByAnnotationClasses($annotationsClasses) instanceof DoctrineAnnotationTagValueNode;
    }
    public function findOneByAnnotationClass(string $desiredClass): ?DoctrineAnnotationTagValueNode
    {
        $foundTagValueNodes = $this->findByAnnotationClass($desiredClass);
        return $foundTagValueNodes[0] ?? null;
    }
    /**
     * @template T of \PHPStan\PhpDocParser\Ast\Node
     * @param class-string<T> $typeToRemove
     */
    public function removeByType(string $typeToRemove, ?string $name = null): bool
    {
        $hasChanged = \false;
        if ($name === '') {
            $name = null;
        }
        $phpDocNodeTraverser = new NodeTraverser([new CallablePhpDocNodeVisitor(static function (Node $node) use ($typeToRemove, &$hasChanged, $name): ?int {
            if ($node instanceof PhpDocTagNode && $node->value instanceof $typeToRemove) {
                // keep special annotation for tools
                if (strncmp($node->name, '@psalm-', strlen('@psalm-')) === 0) {
                    return NodeTraverser::DONT_TRAVERSE_CHILDREN;
                }
                if (strncmp($node->name, '@phpstan-', strlen('@phpstan-')) === 0) {
                    return NodeTraverser::DONT_TRAVERSE_CHILDREN;
                }
                if ($name !== null && $node->value instanceof VarTagValueNode && $node->value->variableName !== '$' . ltrim($name, '$')) {
                    return NodeTraverser::DONT_TRAVERSE_CHILDREN;
                }
                $hasChanged = \true;
                return NodeTraverser::REMOVE_NODE;
            }
            if (!$node instanceof $typeToRemove) {
                return null;
            }
            $hasChanged = \true;
            return NodeTraverser::REMOVE_NODE;
        })]);
        $phpDocNodeTraverser->traverse([$this->phpDocNode]);
        return $hasChanged;
    }
    public function removeByName(string $tagName): bool
    {
        $tagName = '@' . ltrim($tagName, '@');
        $hasChanged = \false;
        $phpDocNodeTraverser = new NodeTraverser([new CallablePhpDocNodeVisitor(static function (Node $node) use ($tagName, &$hasChanged): ?int {
            if ($node instanceof PhpDocTagNode && $node->name === $tagName) {
                $hasChanged = \true;
                return NodeTraverser::REMOVE_NODE;
            }
            return null;
        })]);
        $phpDocNodeTraverser->traverse([$this->phpDocNode]);
        return $hasChanged;
    }
    public function addTagValueNode(PhpDocTagValueNode $phpDocTagValueNode): void
    {
        if ($phpDocTagValueNode instanceof DoctrineAnnotationTagValueNode) {
            $name = '@\\' . $phpDocTagValueNode->identifierTypeNode;
            $spacelessPhpDocTagNode = new SpacelessPhpDocTagNode($name, $phpDocTagValueNode);
            $this->addPhpDocTagNode($spacelessPhpDocTagNode);
            return;
        }
        $name = $this->resolveNameForPhpDocTagValueNode($phpDocTagValueNode);
        if (!is_string($name)) {
            throw new ShouldNotHappenException(sprintf('Name could not be resolved for "%s" tag value node. Complete it to %s::TAGS_TYPES_TO_NAMES constant', get_class($phpDocTagValueNode), self::class));
        }
        $phpDocTagNode = new PhpDocTagNode($name, $phpDocTagValueNode);
        $this->addPhpDocTagNode($phpDocTagNode);
    }
    public function isNewNode(): bool
    {
        if ($this->phpDocNode->children === []) {
            return \false;
        }
        return $this->tokenIterator->getTokenCount() === 0;
    }
    public function isSingleLine(): bool
    {
        return $this->isSingleLine;
    }
    public function hasInvalidTag(string $name): bool
    {
        // fallback for invalid tag value node
        foreach ($this->phpDocNode->children as $phpDocChildNode) {
            if (!$phpDocChildNode instanceof PhpDocTagNode) {
                continue;
            }
            if ($phpDocChildNode->name !== $name) {
                continue;
            }
            if (!$phpDocChildNode->value instanceof InvalidTagValueNode) {
                continue;
            }
            return \true;
        }
        return \false;
    }
    public function getReturnTagValue(): ?ReturnTagValueNode
    {
        $returnTagValueNodes = $this->phpDocNode->getReturnTagValues();
        return $returnTagValueNodes[0] ?? null;
    }
    public function getParamTagValueByName(string $name): ?ParamTagValueNode
    {
        $desiredParamNameWithDollar = '$' . ltrim($name, '$');
        foreach ($this->getParamTagValueNodes() as $paramTagValueNode) {
            if ($paramTagValueNode->parameterName !== $desiredParamNameWithDollar) {
                continue;
            }
            return $paramTagValueNode;
        }
        return null;
    }
    /**
     * @return string[]
     */
    public function getTemplateNames(): array
    {
        $templateNames = [];
        foreach ($this->phpDocNode->getTemplateTagValues() as $templateTagValueNode) {
            $templateNames[] = $templateTagValueNode->name;
        }
        return $templateNames;
    }
    public function makeMultiLined(): void
    {
        $this->isSingleLine = \false;
    }
    /**
     * The PhpDocInfo is moved to the new node on node replacement, while the original node can be freed.
     * Then the node that holds it now takes over.
     */
    public function changeNodeIfFreed(\PhpParser\Node $node): void
    {
        if ($this->nodeReference->get() instanceof \PhpParser\Node) {
            return;
        }
        $this->nodeReference = WeakReference::create($node);
    }
    public function isForNode(\PhpParser\Node $node): bool
    {
        return $this->nodeReference->get() === $node;
    }
    public function getNode(): \PhpParser\Node
    {
        $node = $this->nodeReference->get();
        if (!$node instanceof \PhpParser\Node) {
            throw new ShouldNotHappenException('The node of this PhpDocInfo was already freed');
        }
        return $node;
    }
    /**
     * @return string[]
     */
    public function getAnnotationClassNames(): array
    {
        /** @var IdentifierTypeNode[] $identifierTypeNodes */
        $identifierTypeNodes = $this->phpDocNodeByTypeFinder->findByType($this->phpDocNode, IdentifierTypeNode::class);
        $resolvedClasses = [];
        foreach ($identifierTypeNodes as $identifierTypeNode) {
            $resolvedClasses[] = ltrim($identifierTypeNode->name, '@');
        }
        return $resolvedClasses;
    }
    /**
     * @return string[]
     */
    public function getGenericTagClassNames(): array
    {
        /** @var GenericTagValueNode[] $genericTagValueNodes */
        $genericTagValueNodes = $this->phpDocNodeByTypeFinder->findByType($this->phpDocNode, GenericTagValueNode::class);
        $resolvedClasses = [];
        foreach ($genericTagValueNodes as $genericTagValueNode) {
            if ($genericTagValueNode->value === '') {
                continue;
            }
            // add default original value
            $resolvedClasses[] = $genericTagValueNode->value;
            if (strpos($genericTagValueNode->value, '::') === \false) {
                // keep the import for the leading class reference in "@see Foo some description"
                $leadingReference = strtok($genericTagValueNode->value, " \t\n\r");
                if ($leadingReference !== \false && $leadingReference !== $genericTagValueNode->value) {
                    try {
                        RectorAssert::className($leadingReference);
                        $resolvedClasses[] = $leadingReference;
                    } catch (InvalidArgumentException $exception) {
                        continue;
                    }
                }
                continue;
            }
            // add resolved class name if any
            $resolvedClass = $genericTagValueNode->getAttribute(PhpDocAttributeKey::RESOLVED_CLASS);
            if ($resolvedClass === null) {
                $resolvedClasses[] = $genericTagValueNode->value;
                continue;
            }
            $resolvedClasses[] = $resolvedClass;
        }
        return $resolvedClasses;
    }
    /**
     * @return string[]
     */
    public function getInlineGenericUsesTagClassNames(): array
    {
        $printedPhpDocNode = (string) $this->phpDocNode;
        if (strpos($printedPhpDocNode, '{') === \false) {
            return [];
        }
        $matches = Strings::matchAll($printedPhpDocNode, self::INLINE_GENERIC_USES_CLASS_REFERENCE_REGEX);
        $classNames = [];
        foreach ($matches as $match) {
            $reference = $match['class_name'];
            $resolvedClassNames = $this->resolveInlineGenericUsesReferenceClassNames($reference);
            if ($resolvedClassNames === []) {
                continue;
            }
            $classNames = array_merge($classNames, $resolvedClassNames);
        }
        return array_unique($classNames);
    }
    /**
     * @return string[]
     */
    public function getConstFetchNodeClassNames(): array
    {
        $classNames = [];
        $phpDocNodeTraverser = new NodeTraverser([new CallablePhpDocNodeVisitor(static function (Node $node) use (&$classNames): ?ConstTypeNode {
            if (!$node instanceof ConstTypeNode) {
                return null;
            }
            if (!$node->constExpr instanceof ConstFetchNode) {
                return null;
            }
            $classNames[] = $node->constExpr->getAttribute(PhpDocAttributeKey::RESOLVED_CLASS);
            return $node;
        })]);
        $phpDocNodeTraverser->traverse([$this->phpDocNode]);
        return $classNames;
    }
    /**
     * @return string[]
     */
    public function getArrayItemNodeClassNames(): array
    {
        $classNames = [];
        $phpDocNodeTraverser = new NodeTraverser([new CallablePhpDocNodeVisitor(static function (Node $node) use (&$classNames): ?ArrayItemNode {
            if (!$node instanceof ArrayItemNode) {
                return null;
            }
            $resolvedClass = $node->getAttribute(PhpDocAttributeKey::RESOLVED_CLASS);
            if ($resolvedClass !== null) {
                $classNames[] = $resolvedClass;
            }
            $resolvedKeyClass = $node->getAttribute(PhpDocAttributeKey::RESOLVED_KEY_CLASS);
            if ($resolvedKeyClass !== null) {
                $classNames[] = $resolvedKeyClass;
            }
            return $node;
        })]);
        $phpDocNodeTraverser->traverse([$this->phpDocNode]);
        return $classNames;
    }
    /**
     * @param class-string $desiredClass
     * @return DoctrineAnnotationTagValueNode[]
     */
    public function findByAnnotationClass(string $desiredClass): array
    {
        return $this->phpDocNodeByTypeFinder->findDoctrineAnnotationsByClass($this->phpDocNode, $desiredClass);
    }
    private function resolveNameForPhpDocTagValueNode(PhpDocTagValueNode $phpDocTagValueNode): ?string
    {
        foreach (self::TAGS_TYPES_TO_NAMES as $tagValueNodeType => $name) {
            /** @var class-string<PhpDocTagValueNode> $tagValueNodeType */
            if ($phpDocTagValueNode instanceof $tagValueNodeType) {
                return $name;
            }
        }
        return null;
    }
    /**
     * @return string[]
     */
    private function resolveInlineGenericUsesReferenceClassNames(string $reference): array
    {
        $reference = explode('|', $reference, 2)[0];
        $reference = explode('::', $reference, 2)[0];
        $referenceToResolve = $reference;
        $reference = ltrim($reference, '\\');
        try {
            RectorAssert::className($reference);
        } catch (InvalidArgumentException $exception) {
            return [];
        }
        // fqcn not reference to any use statements
        if (strncmp($referenceToResolve, '\\', strlen('\\')) === 0) {
            return [$referenceToResolve];
        }
        $nameScope = $this->nameScopeFactory->createNameScopeFromNodeWithoutTemplateTypes($this->getNode());
        $resolvedClassName = $nameScope->resolveStringName($referenceToResolve);
        if (strpos($reference, '\\') !== \false) {
            // Keep both forms: resolved class for namespace-aware matching and original class
            // for alias-partial matching in unused import checks.
            return array_unique([$resolvedClassName, $reference]);
        }
        return [$resolvedClassName];
    }
    /**
     * @return \PHPStan\Type\MixedType|\PHPStan\Type\Type
     */
    private function getTypeOrMixed(?PhpDocTagValueNode $phpDocTagValueNode)
    {
        if (!$phpDocTagValueNode instanceof PhpDocTagValueNode) {
            return new MixedType();
        }
        return $this->staticTypeMapper->mapPHPStanPhpDocTypeToPHPStanType($phpDocTagValueNode, $this->getNode());
    }
}
