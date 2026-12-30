<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Class_\TranslationLoadPathToLoadPathsRector\TranslationLoadPathToLoadPathsRectorTest;
/**
 * @see https://github.com/laravel/framework/blob/v10.0.0/src/Illuminate/Translation/FileLoader.php
 * @see TranslationLoadPathToLoadPathsRectorTest
 */
final class TranslationLoadPathToLoadPathsRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=10.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace the removed FileLoader::loadPath() method with loadPaths() in custom translation loaders', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Translation\FileLoader;

class CustomLoader extends FileLoader
{
    public function load($locale, $group, $namespace = null)
    {
        return $this->loadPath($this->path, $locale, $group);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Translation\FileLoader;

class CustomLoader extends FileLoader
{
    public function load($locale, $group, $namespace = null)
    {
        return $this->loadPaths($this->paths, $locale, $group);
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
     * @param  Class_  $node
     */
    public function refactor(Node $node): ?Class_
    {
        if (!$this->isObjectType($node, new ObjectType('Illuminate\Translation\FileLoader'))) {
            return null;
        }
        // the class keeps its own version
        if ($node->getMethod('loadPath') !== null || $node->getProperty('path') !== null) {
            return null;
        }
        $hasChanged = \false;
        $this->traverseNodesWithCallable($node->getMethods(), function (Node $subNode) use (&$hasChanged): ?MethodCall {
            if (!$subNode instanceof MethodCall || $subNode->isFirstClassCallable()) {
                return null;
            }
            if (!$this->isName($subNode->var, 'this') || !$this->isName($subNode->name, 'loadPath')) {
                return null;
            }
            $pathArg = $subNode->getArgs()[0] ?? null;
            if (!$pathArg instanceof Arg || $pathArg->unpack || $pathArg->name instanceof Identifier) {
                return null;
            }
            if ($pathArg->value instanceof PropertyFetch && $this->isName($pathArg->value->var, 'this') && $this->isName($pathArg->value->name, 'path')) {
                $pathArg->value->name = new Identifier('paths');
            } else {
                $pathArg->value = new Array_([new ArrayItem($pathArg->value)]);
            }
            $subNode->name = new Identifier('loadPaths');
            $hasChanged = \true;
            return $subNode;
        });
        return $hasChanged ? $node : null;
    }
}
