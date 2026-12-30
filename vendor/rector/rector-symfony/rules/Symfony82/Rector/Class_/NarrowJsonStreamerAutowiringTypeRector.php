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
 * @changelog https://github.com/symfony/symfony/blob/8.3/UPGRADE-8.2.md#jsonstreamer
 * @see \Rector\Symfony\Tests\Symfony82\Rector\Class_\NarrowJsonStreamerAutowiringTypeRector\NarrowJsonStreamerAutowiringTypeRectorTest
 */
final class NarrowJsonStreamerAutowiringTypeRector extends AbstractRector implements ComposerPackageConstraintInterface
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
     * @var array<string, array{string, string}>
     */
    private const NEW_TYPE_AND_METHOD_BY_DEPRECATED_TYPE = ['Symfony\Component\JsonStreamer\JsonStreamWriter' => ['Symfony\Component\JsonStreamer\StreamWriterInterface', 'write'], 'Symfony\Component\JsonStreamer\JsonStreamReader' => ['Symfony\Component\JsonStreamer\StreamReaderInterface', 'read']];
    public function __construct(AutowiredMethodAnalyzer $autowiredMethodAnalyzer, AutowiredParamUsageAnalyzer $autowiredParamUsageAnalyzer)
    {
        $this->autowiredMethodAnalyzer = $autowiredMethodAnalyzer;
        $this->autowiredParamUsageAnalyzer = $autowiredParamUsageAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/json-streamer', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change deprecated autowired JsonStreamWriter and JsonStreamReader to their interfaces, if only write() or read() is called on them', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\JsonStreamer\JsonStreamWriter;
use Symfony\Component\TypeInfo\Type;

final class SomeService
{
    public function __construct(
        private JsonStreamWriter $jsonStreamWriter
    ) {
    }

    public function run(array $data): string
    {
        return (string) $this->jsonStreamWriter->write($data, Type::array());
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\JsonStreamer\StreamWriterInterface;
use Symfony\Component\TypeInfo\Type;

final class SomeService
{
    public function __construct(
        private StreamWriterInterface $jsonStreamWriter
    ) {
    }

    public function run(array $data): string
    {
        return (string) $this->jsonStreamWriter->write($data, Type::array());
    }
}
CODE_SAMPLE
), new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\JsonStreamer\JsonStreamWriter;
use Symfony\Component\TypeInfo\Type;

final class SomeController extends AbstractController
{
    public function index(JsonStreamWriter $jsonStreamWriter): Response
    {
        return new Response((string) $jsonStreamWriter->write([], Type::array()));
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\JsonStreamer\StreamWriterInterface;
use Symfony\Component\TypeInfo\Type;

final class SomeController extends AbstractController
{
    public function index(StreamWriterInterface $jsonStreamWriter): Response
    {
        return new Response((string) $jsonStreamWriter->write([], Type::array()));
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
                if (!$param->type instanceof Name) {
                    continue;
                }
                $newTypeAndMethod = self::NEW_TYPE_AND_METHOD_BY_DEPRECATED_TYPE[$this->getName($param->type)] ?? null;
                if ($newTypeAndMethod === null) {
                    continue;
                }
                [$newType, $methodName] = $newTypeAndMethod;
                if (!$this->autowiredParamUsageAnalyzer->isOnlyCalledWith($node, $classMethod, $param, [$methodName])) {
                    continue;
                }
                $param->type = new FullyQualified($newType);
                $hasChanged = \true;
            }
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
}
