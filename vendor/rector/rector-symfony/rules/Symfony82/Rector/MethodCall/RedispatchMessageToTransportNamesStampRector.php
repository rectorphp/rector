<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony82\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.2/UPGRADE-8.2.md#messenger
 * @see \Rector\Symfony\Tests\Symfony82\Rector\MethodCall\RedispatchMessageToTransportNamesStampRector\RedispatchMessageToTransportNamesStampRectorTest
 */
final class RedispatchMessageToTransportNamesStampRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const MESSAGE_BUS_INTERFACE = 'Symfony\Component\Messenger\MessageBusInterface';
    /**
     * @var string
     */
    private const REDISPATCH_MESSAGE_CLASS = 'Symfony\Component\Messenger\Message\RedispatchMessage';
    /**
     * @var string
     */
    private const ENVELOPE_CLASS = 'Symfony\Component\Messenger\Envelope';
    /**
     * @var string
     */
    private const TRANSPORT_NAMES_STAMP_CLASS = 'Symfony\Component\Messenger\Stamp\TransportNamesStamp';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/messenger', '>=8.2');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated RedispatchMessage dispatched on a message bus with the message and a TransportNamesStamp', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Messenger\MessageBusInterface;

final class SomeService
{
    public function run(MessageBusInterface $bus, object $message): void
    {
        $bus->dispatch(new RedispatchMessage($message, 'async'));
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

final class SomeService
{
    public function run(MessageBusInterface $bus, object $message): void
    {
        $bus->dispatch($message, [new TransportNamesStamp('async')]);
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
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if (!$this->isName($node->name, 'dispatch')) {
            return null;
        }
        if ($node->isPartialFunctionApplication() || count($node->getRawArgs()) !== 1) {
            return null;
        }
        $new = $node->getArgs()[0]->value;
        if (!$new instanceof New_ || !$this->isName($new->class, self::REDISPATCH_MESSAGE_CLASS)) {
            return null;
        }
        if ($new->isPartialFunctionApplication() || count($new->getRawArgs()) !== 2) {
            return null;
        }
        [$messageArg, $transportNamesArg] = $new->getArgs();
        if ($messageArg->name instanceof Node || $transportNamesArg->name instanceof Node) {
            return null;
        }
        if ($messageArg->unpack || $transportNamesArg->unpack) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType(self::MESSAGE_BUS_INTERFACE))) {
            return null;
        }
        // empty transport names mean routed senders since 8.2, so only known non-empty values are safe
        $transportNamesType = $this->getType($transportNamesArg->value);
        if (!$transportNamesType->isNonEmptyString()->yes() && !$transportNamesType->isIterableAtLeastOnce()->yes()) {
            return null;
        }
        if ($this->isObjectType($messageArg->value, new ObjectType(self::ENVELOPE_CLASS))) {
            return null;
        }
        $transportNamesStamp = new New_(new FullyQualified(self::TRANSPORT_NAMES_STAMP_CLASS), [new Arg($transportNamesArg->value)]);
        $node->args = [new Arg($messageArg->value), new Arg(new Array_([new ArrayItem($transportNamesStamp)]))];
        return $node;
    }
}
