<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Symfony82\NodeAnalyzer\AutowiredParamUsageAnalyzer;
use Rector\ValueObject\MethodName;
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
    private AutowiredParamUsageAnalyzer $autowiredParamUsageAnalyzer;
    /**
     * @var array<string, array{string, string}>
     */
    private const NEW_TYPE_AND_METHOD_BY_DEPRECATED_TYPE = ['Symfony\Component\JsonStreamer\JsonStreamWriter' => ['Symfony\Component\JsonStreamer\StreamWriterInterface', 'write'], 'Symfony\Component\JsonStreamer\JsonStreamReader' => ['Symfony\Component\JsonStreamer\StreamReaderInterface', 'read']];
    public function __construct(AutowiredParamUsageAnalyzer $autowiredParamUsageAnalyzer)
    {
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
        $constructClassMethod = $node->getMethod(MethodName::CONSTRUCT);
        if (!$constructClassMethod instanceof ClassMethod) {
            return null;
        }
        $hasChanged = \false;
        foreach ($constructClassMethod->params as $param) {
            if (!$param->type instanceof Name) {
                continue;
            }
            foreach (self::NEW_TYPE_AND_METHOD_BY_DEPRECATED_TYPE as $deprecatedType => [$newType, $methodName]) {
                if (!$this->isName($param->type, $deprecatedType)) {
                    continue;
                }
                if (!$this->autowiredParamUsageAnalyzer->isOnlyCalledWith($node, $constructClassMethod, $param, [$methodName])) {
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
