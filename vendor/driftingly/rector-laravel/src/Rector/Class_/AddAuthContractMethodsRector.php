<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Class_;

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\MissingContractMethodAnalyzer;
use RectorLaravel\Tests\Rector\Class_\AddAuthContractMethodsRector\AddAuthContractMethodsRectorTest;
/**
 * @see https://laravel.com/docs/11.x/upgrade#the-user-provider-contract
 * @see AddAuthContractMethodsRectorTest
 */
final class AddAuthContractMethodsRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private MissingContractMethodAnalyzer $missingContractMethodAnalyzer;
    /**
     * @var string
     */
    private const AUTHENTICATABLE = 'Illuminate\Contracts\Auth\Authenticatable';
    public function __construct(MissingContractMethodAnalyzer $missingContractMethodAnalyzer)
    {
        $this->missingContractMethodAnalyzer = $missingContractMethodAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add the methods that Authenticatable and UserProvider contracts require to their custom implementations', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Contracts\Auth\Authenticatable;

class ApiUser implements Authenticatable
{
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Contracts\Auth\Authenticatable;

class ApiUser implements Authenticatable
{
    public function getAuthPasswordName(): string
    {
        return 'password';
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
        $hasChanged = \false;
        if ($this->missingContractMethodAnalyzer->isMissing($node, self::AUTHENTICATABLE, 'getAuthPasswordName')) {
            $node->stmts[] = $this->createGetAuthPasswordName();
            $hasChanged = \true;
        }
        if ($this->missingContractMethodAnalyzer->isMissing($node, 'Illuminate\Contracts\Auth\UserProvider', 'rehashPasswordIfRequired')) {
            $node->stmts[] = $this->createRehashPasswordIfRequired();
            $hasChanged = \true;
        }
        return $hasChanged ? $node : null;
    }
    private function createGetAuthPasswordName(): ClassMethod
    {
        return new ClassMethod('getAuthPasswordName', ['flags' => Modifiers::PUBLIC, 'returnType' => new Identifier('string'), 'stmts' => [new Return_(new String_('password'))]]);
    }
    /**
     * The provider did not rehash passwords before, so the body stays empty
     */
    private function createRehashPasswordIfRequired(): ClassMethod
    {
        return new ClassMethod('rehashPasswordIfRequired', ['flags' => Modifiers::PUBLIC, 'params' => [new Param(new Variable('user'), null, new FullyQualified(self::AUTHENTICATABLE)), new Param(new Variable('credentials'), null, new Identifier('array')), new Param(new Variable('force'), new ConstFetch(new Name('false')), new Identifier('bool'))], 'returnType' => new Identifier('void'), 'stmts' => []]);
    }
}
