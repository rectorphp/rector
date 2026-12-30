<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Trait_;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\HasUuidsToHasVersion4UuidsRector\HasUuidsToHasVersion4UuidsRectorTest;
/**
 * Only for the upgrade to Laravel 12, as HasUuids is a valid choice of UUIDv7 since then
 *
 * @see https://laravel.com/docs/12.x/upgrade#models-and-uuidv7
 * @see HasUuidsToHasVersion4UuidsRectorTest
 */
final class HasUuidsToHasVersion4UuidsRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const HAS_UUIDS = 'Illuminate\Database\Eloquent\Concerns\HasUuids';
    /**
     * @var string
     */
    private const HAS_VERSION_4_UUIDS = 'Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=12.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change HasUuids trait to HasVersion4Uuids, to keep the ordered UUIDv4 ids of Laravel 11', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasUuids;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Class_::class, Trait_::class];
    }
    /**
     * @param  Class_|Trait_  $node
     * @return \PhpParser\Node\Stmt\Class_|\PhpParser\Node\Stmt\Trait_|null
     */
    public function refactor(Node $node)
    {
        // the class creates the id on its own
        if ($node->getMethod('newUniqueId') !== null) {
            return null;
        }
        // HasVersion7Uuids is renamed to HasUuids in the same upgrade, keep the UUIDv7
        if (strpos($this->getFile()->getOriginalFileContent(), 'HasVersion7Uuids') !== \false) {
            return null;
        }
        $hasChanged = \false;
        foreach ($node->getTraitUses() as $traitUse) {
            // includes names in "insteadof" and "as" adaptations
            $this->traverseNodesWithCallable($traitUse, function (Node $subNode) use (&$hasChanged): ?FullyQualified {
                if (!$subNode instanceof Name || !$this->isName($subNode, self::HAS_UUIDS)) {
                    return null;
                }
                $hasChanged = \true;
                return new FullyQualified(self::HAS_VERSION_4_UUIDS);
            });
        }
        return $hasChanged ? $node : null;
    }
}
