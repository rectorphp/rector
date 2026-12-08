<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\StaticCall;

use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name\FullyQualified;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\RuleDoc\CodeSample\ConfiguredCodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\StaticCall\StaticCallToNewRector\StaticCallToNewRectorTest;
use RectorLaravel\ValueObject\StaticCallToNew;
use RectorPrefix202612\Webmozart\Assert\Assert;
/**
 * @see StaticCallToNewRectorTest
 */
final class StaticCallToNewRector extends AbstractRector implements ConfigurableRectorInterface
{
    /**
     * @var array<string, list<StaticCallToNew>>
     */
    private array $staticCallsToNewByMethod = [];
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change configured static calls to new Instance', [new ConfiguredCodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        $collection = \Illuminate\Support\Collection::make([]);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        $collection = new \Illuminate\Support\Collection([]);
    }
}
CODE_SAMPLE
, [new StaticCallToNew('Illuminate\Support\Collection', 'make')])]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [StaticCall::class];
    }
    /**
     * @param  StaticCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->isFirstClassCallable()) {
            return null;
        }
        $methodName = $this->getName($node->name);
        if ($methodName === null) {
            return null;
        }
        foreach ($this->staticCallsToNewByMethod[strtolower($methodName)] ?? [] as $staticCallToNew) {
            if (!$this->isName($node->class, $staticCallToNew->getClass())) {
                continue;
            }
            return new New_(new FullyQualified($staticCallToNew->getClass()), $node->getArgs());
        }
        return null;
    }
    /**
     * @param  mixed[]  $configuration
     */
    public function configure(array $configuration): void
    {
        Assert::allIsAOf($configuration, StaticCallToNew::class);
        // keyed by lowercased method name, as method names are case-insensitive
        $this->staticCallsToNewByMethod = [];
        foreach ($configuration as $staticCallToNew) {
            $this->staticCallsToNewByMethod[strtolower($staticCallToNew->getMethod())][] = $staticCallToNew;
        }
    }
}
