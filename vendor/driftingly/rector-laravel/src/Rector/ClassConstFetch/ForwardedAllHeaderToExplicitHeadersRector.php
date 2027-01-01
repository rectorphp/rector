<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\ClassConstFetch;

use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\BitwiseOr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Name;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\ClassConstFetch\ForwardedAllHeaderToExplicitHeadersRector\ForwardedAllHeaderToExplicitHeadersRectorTest;
/**
 * @see https://laravel.com/docs/9.x/upgrade#trusted-proxies
 * @see ForwardedAllHeaderToExplicitHeadersRectorTest
 */
final class ForwardedAllHeaderToExplicitHeadersRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=9.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace the removed Request::HEADER_X_FORWARDED_ALL constant with the explicit list of headers', [new CodeSample(<<<'CODE_SAMPLE'
protected $headers = Request::HEADER_X_FORWARDED_ALL;
CODE_SAMPLE
, <<<'CODE_SAMPLE'
protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_AWS_ELB;
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ClassConstFetch::class];
    }
    /**
     * @param  ClassConstFetch  $node
     */
    public function refactor(Node $node): ?BitwiseOr
    {
        if (!$node->class instanceof Name || !$this->isName($node->name, 'HEADER_X_FORWARDED_ALL')) {
            return null;
        }
        if (!$this->isObjectType($node->class, new ObjectType('RectorPrefix202701\Symfony\Component\HttpFoundation\Request')) && !$this->isObjectType($node->class, new ObjectType('Illuminate\Http\Request'))) {
            return null;
        }
        $class = $node->class;
        return new BitwiseOr(new BitwiseOr(new BitwiseOr(new BitwiseOr(new ClassConstFetch($class, 'HEADER_X_FORWARDED_FOR'), new ClassConstFetch($class, 'HEADER_X_FORWARDED_HOST')), new ClassConstFetch($class, 'HEADER_X_FORWARDED_PORT')), new ClassConstFetch($class, 'HEADER_X_FORWARDED_PROTO')), new ClassConstFetch($class, 'HEADER_X_FORWARDED_AWS_ELB'));
    }
}
