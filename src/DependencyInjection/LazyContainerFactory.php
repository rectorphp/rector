<?php

declare (strict_types=1);
namespace Rector\DependencyInjection;

use RectorPrefix202701\Entropy\Console\Output\OutputPrinter;
use PhpParser\Lexer;
use PHPStan\Analyser\CalledMethodProcessor;
use PHPStan\Analyser\NodeScopeResolver;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\BetterReflection\Reflector\Reflector;
use PHPStan\Parser\Parser;
use PHPStan\Php\PhpVersionFactory;
use PHPStan\PhpDoc\TypeNodeResolver;
use PHPStan\PhpDocParser\ParserConfig;
use PHPStan\Reflection\ClassReflectionFactory;
use PHPStan\Reflection\ReflectionProvider;
use Rector\Application\FileProcessor;
use Rector\Application\Provider\CurrentFileProvider;
use Rector\Application\RectorRegistry;
use Rector\BetterPhpDocParser\Comment\CommentsMerger;
use Rector\Caching\Cache;
use Rector\Caching\CacheFactory;
use Rector\Config\RectorConfig;
use Rector\Configuration\ConfigurationRuleFilter;
use Rector\Configuration\RenamedClassesDataCollector;
use Rector\Console\Command\ComposerBasedCommand;
use Rector\Console\Command\DumpConfigCommand;
use Rector\Console\Command\ListRulesCommand;
use Rector\Console\Command\ProcessCommand;
use Rector\Console\Command\ValidateConfigCommand;
use Rector\Console\Command\WorkerCommand;
use Rector\Console\Rule\AllRectorRulesProvider;
use Rector\Contract\PhpParser\DecoratingNodeVisitorInterface;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\DependencyInjection\PHPStanServicesFactory;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\NodeTypeResolver\Reflection\BetterReflection\SourceLocatorProvider\DynamicSourceLocatorProvider;
use Rector\PhpAttribute\AnnotationToAttributeMapper;
use Rector\PhpAttribute\AnnotationToAttributeMapper\ArrayAnnotationToAttributeMapper;
use Rector\PhpAttribute\AnnotationToAttributeMapper\ArrayItemNodeAnnotationToAttributeMapper;
use Rector\PhpAttribute\AnnotationToAttributeMapper\CurlyListNodeAnnotationToAttributeMapper;
use Rector\PhpAttribute\AnnotationToAttributeMapper\DoctrineAnnotationAnnotationToAttributeMapper;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
use Rector\PhpParser\Comparing\NodeComparator;
use Rector\PhpParser\Node\NodeFactory;
use Rector\PhpParser\NodeVisitor\AssignedToNodeVisitor;
use Rector\PhpParser\NodeVisitor\ByRefNodeVisitor;
use Rector\PhpParser\NodeVisitor\CallLikeReflectionNodeVisitor;
use Rector\PhpParser\NodeVisitor\ClosureWithUnknownCallerNodeVisitor;
use Rector\PhpParser\NodeVisitor\ContextNodeVisitor;
use Rector\PhpParser\NodeVisitor\DefaultValueNodeVisitor;
use Rector\PhpParser\NodeVisitor\ForeachKeyNodeVisitor;
use Rector\PhpParser\NodeVisitor\IncludeScopeNodeVisitor;
use Rector\PhpParser\NodeVisitor\LocalVariableScopeNodeVisitor;
use Rector\PhpParser\NodeVisitor\NameAndArgNodeVisitor;
use Rector\PhpParser\NodeVisitor\PhpVersionConditionNodeVisitor;
use Rector\PhpParser\NodeVisitor\ReboundClosureNodeVisitor;
use Rector\PhpParser\NodeVisitor\StringCallbackNodeVisitor;
use Rector\PostRector\Application\PostFileProcessor;
use Rector\Rector\AbstractRector;
use RectorLaravel\NodeVisitor\ArrayDimFetchContextNodeVisitor;
use RectorLaravel\NodeVisitor\ArrGetSkipNodeVisitor;
use RectorLaravel\NodeVisitor\RandomEnumContextNodeVisitor;
use RectorLaravel\NodeVisitor\RouteGroupNamespaceNodeVisitor;
use RectorPrefix202701\Webmozart\Assert\Assert;
final class LazyContainerFactory
{
    /**
     * @var array<class-string<DecoratingNodeVisitorInterface>>
     */
    private const DECORATING_NODE_VISITOR_CLASSES = [
        CallLikeReflectionNodeVisitor::class,
        PhpVersionConditionNodeVisitor::class,
        AssignedToNodeVisitor::class,
        ByRefNodeVisitor::class,
        ContextNodeVisitor::class,
        LocalVariableScopeNodeVisitor::class,
        NameAndArgNodeVisitor::class,
        DefaultValueNodeVisitor::class,
        ClosureWithUnknownCallerNodeVisitor::class,
        ReboundClosureNodeVisitor::class,
        StringCallbackNodeVisitor::class,
        ForeachKeyNodeVisitor::class,
        IncludeScopeNodeVisitor::class,
        // rector-laravel registers these via extension-installer, that can be shadowed by the project one
        ArrayDimFetchContextNodeVisitor::class,
        ArrGetSkipNodeVisitor::class,
        RandomEnumContextNodeVisitor::class,
        RouteGroupNamespaceNodeVisitor::class,
    ];
    /**
     * @var array<class-string>
     */
    private const PUBLIC_PHPSTAN_SERVICE_TYPES = [ScopeFactory::class, TypeNodeResolver::class, NodeScopeResolver::class, ReflectionProvider::class, PhpVersionFactory::class, Reflector::class, ClassReflectionFactory::class, CalledMethodProcessor::class];
    public function create(): RectorConfig
    {
        $rectorConfig = new RectorConfig();
        $rectorConfig->import(__DIR__ . '/../../config/config.php');
        $this->registerConsole($rectorConfig);
        $this->registerFileProcessing($rectorConfig);
        $this->registerCachingAndResettables($rectorConfig);
        $this->registerNodeNameResolvers($rectorConfig);
        $this->registerRectorAutowiring($rectorConfig);
        $this->registerTaggedServices($rectorConfig);
        $this->registerAnnotationToAttributeSetters($rectorConfig);
        $this->registerNodeVisitorsAndPhpDoc($rectorConfig);
        return $rectorConfig;
    }
    private function registerConsole(RectorConfig $rectorConfig): void
    {
        $rectorConfig->singleton(ConfigurationRuleFilter::class);
        $rectorConfig->singleton(ProcessCommand::class);
        $rectorConfig->singleton(WorkerCommand::class);
        $rectorConfig->singleton(ValidateConfigCommand::class);
        $rectorConfig->singleton(AllRectorRulesProvider::class);
        $rectorConfig->singleton(ListRulesCommand::class);
        $rectorConfig->singleton(ComposerBasedCommand::class);
        $rectorConfig->singleton(DumpConfigCommand::class);
    }
    private function registerFileProcessing(RectorConfig $rectorConfig): void
    {
        $rectorConfig->singleton(FileProcessor::class);
        $rectorConfig->singleton(PostFileProcessor::class);
        $rectorConfig->singleton(RectorRegistry::class);
        $rectorConfig->singleton(DynamicSourceLocatorProvider::class, static function (RectorConfig $rectorConfig): DynamicSourceLocatorProvider {
            $phpStanServicesFactory = $rectorConfig->make(PHPStanServicesFactory::class);
            return $phpStanServicesFactory->createDynamicSourceLocatorProvider();
        });
    }
    private function registerCachingAndResettables(RectorConfig $rectorConfig): void
    {
        // resettable: registering the class makes it discoverable via findByContract(ResettableInterface)
        $rectorConfig->singleton(RenamedClassesDataCollector::class);
        // caching
        $rectorConfig->singleton(Cache::class, static function (RectorConfig $rectorConfig): Cache {
            /** @var CacheFactory $cacheFactory */
            $cacheFactory = $rectorConfig->make(CacheFactory::class);
            return $cacheFactory->create();
        });
    }
    private function registerNodeNameResolvers(RectorConfig $rectorConfig): void
    {
        // node name resolvers
        $rectorConfig->autodiscover(__DIR__ . '/../../rules/Php80/AttributeDecorator');
    }
    private function registerRectorAutowiring(RectorConfig $rectorConfig): void
    {
        $rectorConfig->afterResolving(AbstractRector::class, static function (AbstractRector $rector) use ($rectorConfig): void {
            $rector->autowire($rectorConfig->get(NodeNameResolver::class), $rectorConfig->get(NodeTypeResolver::class), $rectorConfig->get(SimpleCallableNodeTraverser::class), $rectorConfig->get(NodeFactory::class), $rectorConfig->get(NodeComparator::class), $rectorConfig->get(CurrentFileProvider::class), $rectorConfig->get(CommentsMerger::class), $rectorConfig->get(ReflectionProvider::class));
        });
        $rectorConfig->autodiscover(__DIR__ . '/../StaticTypeMapper/PhpParser');
    }
    private function registerTaggedServices(RectorConfig $rectorConfig): void
    {
        // PHP 8.0 attributes
        $rectorConfig->autodiscover(__DIR__ . '/../PhpAttribute/AnnotationToAttributeMapper');
        $rectorConfig->autodiscover(__DIR__ . '/../StaticTypeMapper/PhpDocParser');
        $rectorConfig->autodiscover(__DIR__ . '/../NodeNameResolver/NodeNameResolver');
        $rectorConfig->autodiscover(__DIR__ . '/../NodeTypeResolver/NodeTypeResolver');
        $rectorConfig->autodiscover(__DIR__ . '/../ChangesReporting/Output');
        // one shared printer, so silencing it, e.g. for JSON output, applies everywhere
        $rectorConfig->singleton(OutputPrinter::class);
    }
    private function registerAnnotationToAttributeSetters(RectorConfig $rectorConfig): void
    {
        // required-like setter
        $rectorConfig->afterResolving(ArrayAnnotationToAttributeMapper::class, static function (ArrayAnnotationToAttributeMapper $arrayAnnotationToAttributeMapper) use ($rectorConfig): void {
            $annotationToAttributeMapper = $rectorConfig->make(AnnotationToAttributeMapper::class);
            $arrayAnnotationToAttributeMapper->autowire($annotationToAttributeMapper);
        });
        $rectorConfig->afterResolving(ArrayItemNodeAnnotationToAttributeMapper::class, static function (ArrayItemNodeAnnotationToAttributeMapper $arrayItemNodeAnnotationToAttributeMapper) use ($rectorConfig): void {
            $annotationToAttributeMapper = $rectorConfig->make(AnnotationToAttributeMapper::class);
            $arrayItemNodeAnnotationToAttributeMapper->autowire($annotationToAttributeMapper);
        });
        $rectorConfig->afterResolving(CurlyListNodeAnnotationToAttributeMapper::class, static function (CurlyListNodeAnnotationToAttributeMapper $curlyListNodeAnnotationToAttributeMapper) use ($rectorConfig): void {
            $annotationToAttributeMapper = $rectorConfig->make(AnnotationToAttributeMapper::class);
            $curlyListNodeAnnotationToAttributeMapper->autowire($annotationToAttributeMapper);
        });
        $rectorConfig->afterResolving(DoctrineAnnotationAnnotationToAttributeMapper::class, static function (DoctrineAnnotationAnnotationToAttributeMapper $doctrineAnnotationAnnotationToAttributeMapper) use ($rectorConfig): void {
            $annotationToAttributeMapper = $rectorConfig->make(AnnotationToAttributeMapper::class);
            $doctrineAnnotationAnnotationToAttributeMapper->autowire($annotationToAttributeMapper);
        });
    }
    private function registerNodeVisitorsAndPhpDoc(RectorConfig $rectorConfig): void
    {
        $this->registerTagged($rectorConfig, self::DECORATING_NODE_VISITOR_CLASSES, DecoratingNodeVisitorInterface::class);
        $this->createPHPStanServices($rectorConfig);
        // phpdoc-parser
        $rectorConfig->singleton(ParserConfig::class, static fn(RectorConfig $rectorConfig): ParserConfig => new ParserConfig(['lines' => \true, 'indexes' => \true, 'comments' => \true]));
    }
    /**
     * @param array<class-string> $classes
     * @param class-string $tagInterface
     */
    private function registerTagged(RectorConfig $rectorConfig, array $classes, string $tagInterface): void
    {
        foreach ($classes as $class) {
            Assert::isAOf($class, $tagInterface);
            $rectorConfig->singleton($class);
        }
    }
    private function createPHPStanServices(RectorConfig $rectorConfig): void
    {
        $rectorConfig->singleton(Parser::class, static function (RectorConfig $rectorConfig) {
            $phpStanServicesFactory = $rectorConfig->make(PHPStanServicesFactory::class);
            return $phpStanServicesFactory->createPHPStanParser();
        });
        $rectorConfig->singleton(Lexer::class, static function (RectorConfig $rectorConfig) {
            $phpStanServicesFactory = $rectorConfig->make(PHPStanServicesFactory::class);
            return $phpStanServicesFactory->createEmulativeLexer();
        });
        foreach (self::PUBLIC_PHPSTAN_SERVICE_TYPES as $publicPhpstanServiceType) {
            $rectorConfig->singleton($publicPhpstanServiceType, static function (RectorConfig $rectorConfig) use ($publicPhpstanServiceType) {
                $phpStanServicesFactory = $rectorConfig->make(PHPStanServicesFactory::class);
                return $phpStanServicesFactory->getByType($publicPhpstanServiceType);
            });
        }
    }
}
