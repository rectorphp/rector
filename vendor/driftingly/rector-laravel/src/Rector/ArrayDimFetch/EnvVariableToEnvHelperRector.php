<?php

namespace RectorLaravel\Rector\ArrayDimFetch;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\StaticCall;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeVisitor\ArrayDimFetchContextNodeVisitor;
use RectorLaravel\Tests\Rector\ArrayDimFetch\EnvVariableToEnvHelperRector\EnvVariableToEnvHelperRectorTest;
/**
 * @see EnvVariableToEnvHelperRectorTest
 */
final class EnvVariableToEnvHelperRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change env variable to env static call', [new CodeSample(<<<'CODE_SAMPLE'
$_ENV['APP_NAME'];
CODE_SAMPLE
, <<<'CODE_SAMPLE'
\Illuminate\Support\Env::get('APP_NAME');
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [ArrayDimFetch::class];
    }
    /**
     * @param  ArrayDimFetch  $node
     */
    public function refactor(Node $node): ?StaticCall
    {
        if ($node->getAttribute(AttributeKey::IS_BEING_ASSIGNED) === \true) {
            return null;
        }
        // skip contexts that require a variable, e.g. unset($_ENV['KEY']) or $_ENV['KEY'] .= 'x'
        if ($node->getAttribute(ArrayDimFetchContextNodeVisitor::IS_IN_WRITE_CONTEXT) === \true) {
            return null;
        }
        if ($node->getAttribute(ArrayDimFetchContextNodeVisitor::IS_IN_INTERPOLATED_STRING) === \true) {
            return null;
        }
        if (!$this->isName($node->var, '_ENV')) {
            return null;
        }
        if ($node->dim === null) {
            return null;
        }
        return $this->nodeFactory->createStaticCall('Illuminate\Support\Env', 'get', [new Arg($node->dim)]);
    }
}
