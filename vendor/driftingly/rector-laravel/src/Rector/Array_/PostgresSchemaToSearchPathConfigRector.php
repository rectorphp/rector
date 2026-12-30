<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Array_;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\String_;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Array_\PostgresSchemaToSearchPathConfigRector\PostgresSchemaToSearchPathConfigRectorTest;
/**
 * @see https://laravel.com/docs/9.x/upgrade#postgres-schema-configuration
 * @see PostgresSchemaToSearchPathConfigRectorTest
 */
final class PostgresSchemaToSearchPathConfigRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=9.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename the "schema" option of a Postgres connection to "search_path"', [new CodeSample(<<<'CODE_SAMPLE'
return [
    'driver' => 'pgsql',
    'schema' => 'public',
];
CODE_SAMPLE
, <<<'CODE_SAMPLE'
return [
    'driver' => 'pgsql',
    'search_path' => 'public',
];
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Array_::class];
    }
    /**
     * @param  Array_  $node
     */
    public function refactor(Node $node): ?Array_
    {
        $driverItem = $this->matchItem($node, 'driver');
        if (!(($nullsafeVariable1 = $driverItem) ? $nullsafeVariable1->value : null) instanceof String_ || $driverItem->value->value !== 'pgsql') {
            return null;
        }
        $schemaItem = $this->matchItem($node, 'schema');
        if (!$schemaItem instanceof ArrayItem || $this->matchItem($node, 'search_path') instanceof ArrayItem) {
            return null;
        }
        $schemaItem->key = new String_('search_path');
        return $node;
    }
    private function matchItem(Array_ $array, string $key): ?ArrayItem
    {
        $found = null;
        foreach ($array->items as $arrayItem) {
            if ($arrayItem->key instanceof String_ && $arrayItem->key->value === $key) {
                $found = $arrayItem;
                break;
            }
        }
        return $found;
    }
}
