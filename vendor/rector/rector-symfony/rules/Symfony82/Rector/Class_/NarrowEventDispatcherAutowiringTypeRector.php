<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Symfony82\NodeAnalyzer\AutowiredMethodAnalyzer;
use Rector\Symfony\Symfony82\NodeAnalyzer\AutowiredParamUsageAnalyzer;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.3/UPGRADE-8.2.md#dependencyinjection
 * @see \Rector\Symfony\Tests\Symfony82\Rector\Class_\NarrowEventDispatcherAutowiringTypeRector\NarrowEventDispatcherAutowiringTypeRectorTest
 */
final class NarrowEventDispatcherAutowiringTypeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private AutowiredMethodAnalyzer $autowiredMethodAnalyzer;
    /**
     * @readonly
     */
    private AutowiredParamUsageAnalyzer $autowiredParamUsageAnalyzer;
    /**
     * @var string
     */
    private const DEPRECATED_TYPE = 'Symfony\Component\EventDispatcher\EventDispatcherInterface';
    /**
     * @var string
     */
    private const NEW_TYPE = 'Symfony\Contracts\EventDispatcher\EventDispatcherInterface';
    public function __construct(AutowiredMethodAnalyzer $autowiredMethodAnalyzer, AutowiredParamUsageAnalyzer $autowiredParamUsageAnalyzer)
    {
        $this->autowiredMethodAnalyzer = $autowiredMethodAnalyzer;
        $this->autowiredParamUsageAnalyzer = $autowiredParamUsageAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/dependency-injection', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change deprecated autowired EventDispatcherInterface from the component to the contracts one, if only dispatch() is called on it', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class SomeService
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function run(object $event): void
    {
        $this->eventDispatcher->dispatch($event);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class SomeService
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher
    ) {
    }

    public function run(object $event): void
    {
        $this->eventDispatcher->dispatch($event);
    }
}
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;

final class SomeController extends AbstractController
{
    public function index(EventDispatcherInterface $eventDispatcher): Response
    {
        $eventDispatcher->dispatch(new SomeEvent());

        return new Response();
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class SomeController extends AbstractController
{
    public function index(EventDispatcherInterface $eventDispatcher): Response
    {
        $eventDispatcher->dispatch(new SomeEvent());

        return new Response();
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Class_
    {
        $hasChanged = \false;
        foreach ($node->getMethods() as $classMethod) {
            if (!$this->autowiredMethodAnalyzer->isAutowired($node, $classMethod)) {
                continue;
            }
            foreach ($classMethod->params as $param) {
                if (!$param->type instanceof Name || !$this->isName($param->type, self::DEPRECATED_TYPE)) {
                    continue;
                }
                if (!$this->autowiredParamUsageAnalyzer->isOnlyCalledWith($node, $classMethod, $param, ['dispatch'])) {
                    continue;
                }
                $param->type = new FullyQualified(self::NEW_TYPE);
                $hasChanged = \true;
            }
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
}
