<?php

declare (strict_types=1);
namespace Rector\BetterPhpDocParser\PhpDocParser;

use PhpParser\Node;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Use_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use Rector\CodingStyle\NodeAnalyzer\UseImportNameMatcher;
use Rector\Exception\ShouldNotHappenException;
use Rector\Naming\Naming\UseImportsResolver;
use Rector\NodeTypeResolver\Node\AttributeKey;
use WeakReference;
/**
 * Matches "@ORM\Entity" to FQN names based on use imports in the file
 */
final class ClassAnnotationMatcher
{
    /**
     * @readonly
     */
    private UseImportNameMatcher $useImportNameMatcher;
    /**
     * @readonly
     */
    private UseImportsResolver $useImportsResolver;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * Keyed by node object id. The id is reused once a node is freed, so the node is kept as a weak
     * reference to verify the cached names still belong to it.
     *
     * @var array<int, array{WeakReference<Node>, array<string, non-empty-string>}>
     */
    private array $fullyQualifiedNamesByObjectId = [];
    public function __construct(UseImportNameMatcher $useImportNameMatcher, UseImportsResolver $useImportsResolver, ReflectionProvider $reflectionProvider)
    {
        $this->useImportNameMatcher = $useImportNameMatcher;
        $this->useImportsResolver = $useImportsResolver;
        $this->reflectionProvider = $reflectionProvider;
    }
    /**
     * @return non-empty-string
     */
    public function resolveTagFullyQualifiedName(string $tag, Node $node): string
    {
        $objectId = spl_object_id($node);
        [$nodeReference, $fullyQualifiedNames] = $this->fullyQualifiedNamesByObjectId[$objectId] ?? [null, []];
        if ((($nullsafeVariable1 = $nodeReference) ? $nullsafeVariable1->get() : null) !== $node) {
            $fullyQualifiedNames = [];
        }
        if (isset($fullyQualifiedNames[$tag])) {
            return $fullyQualifiedNames[$tag];
        }
        $originalTag = $tag;
        $tag = ltrim($tag, '@');
        if ($tag === '') {
            throw new ShouldNotHappenException();
        }
        $uses = $this->useImportsResolver->resolve();
        $fullyQualifiedClass = $this->resolveFullyQualifiedClass($uses, $node, $tag);
        $fullyQualifiedClass ??= $tag;
        $fullyQualifiedNames[$originalTag] = $fullyQualifiedClass;
        $this->fullyQualifiedNamesByObjectId[$objectId] = [WeakReference::create($node), $fullyQualifiedNames];
        return $fullyQualifiedClass;
    }
    /**
     * @param array<Use_|GroupUse> $uses
     * @return non-empty-string|null
     */
    private function resolveFullyQualifiedClass(array $uses, Node $node, string $tag): ?string
    {
        $scope = $node->getAttribute(AttributeKey::SCOPE);
        if ($scope instanceof Scope) {
            $namespace = $scope->getNamespace();
            if ($namespace !== null) {
                $namespacedTag = $namespace . '\\' . $tag;
                if ($this->isExistingClassOfSameCase($namespacedTag)) {
                    return $namespacedTag;
                }
                if (strpos($tag, '\\') === \false) {
                    return $this->resolveAsAliased($uses, $tag);
                }
                if ($this->isPreslashedExistingClass($tag)) {
                    // Global or absolute Class
                    return $tag;
                }
            }
        }
        return $this->useImportNameMatcher->matchNameWithUses($tag, $uses);
    }
    /**
     * @param array<Use_|GroupUse> $uses
     * @return non-empty-string|null
     */
    private function resolveAsAliased(array $uses, string $tag): ?string
    {
        foreach ($uses as $use) {
            $prefix = $this->useImportsResolver->resolvePrefix($use);
            foreach ($use->uses as $useUse) {
                if (!$useUse->alias instanceof Identifier) {
                    continue;
                }
                if ($useUse->alias->toString() === $tag) {
                    return $prefix . $useUse->name->toString();
                }
            }
        }
        return $this->useImportNameMatcher->matchNameWithUses($tag, $uses);
    }
    /**
     * Class names are case-insensitive, but tags are not, e.g. "@event" is not an "Event" class
     */
    private function isExistingClassOfSameCase(string $class): bool
    {
        if (!$this->reflectionProvider->hasClass($class)) {
            return \false;
        }
        return $this->reflectionProvider->getClass($class)->getName() === $class;
    }
    private function isPreslashedExistingClass(string $tag): bool
    {
        if (strncmp($tag, '\\', strlen('\\')) !== 0) {
            return \false;
        }
        return $this->reflectionProvider->hasClass($tag);
    }
}
