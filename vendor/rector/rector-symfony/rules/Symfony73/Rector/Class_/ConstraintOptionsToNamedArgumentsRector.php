<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony73\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\Enum\SymfonyClass;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Symfony\Tests\Symfony73\Rector\Class_\ConstraintOptionsToNamedArgumentsRector\ConstraintOptionsToNamedArgumentsRectorTest
 */
final class ConstraintOptionsToNamedArgumentsRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ValueResolver $valueResolver)
    {
        $this->valueResolver = $valueResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/validator', '>=7.3');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Refactor Symfony constraints using array options to named arguments syntax for better readability and type safety.', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints\NotBlank;

$constraint = new NotBlank(['message' => 'This field should not be blank.']);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Validator\Constraints\NotBlank;

$constraint = new NotBlank(message: 'This field should not be blank.');
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [New_::class];
    }
    /**
     * @param New_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        // Match classes starting with Symfony\Component\Validator\Constraints\
        if (!$node->class instanceof FullyQualified && !$node->class instanceof Name) {
            return null;
        }
        $className = $this->getName($node->class);
        if (!is_string($className)) {
            return null;
        }
        if (strncmp($className, 'Symfony\Component\Validator\Constraints\\', strlen('Symfony\Component\Validator\Constraints\\')) !== 0 && strncmp($className, 'Symfony\Bridge\Doctrine\Validator\Constraints\\', strlen('Symfony\Bridge\Doctrine\Validator\Constraints\\')) !== 0) {
            return null;
        }
        if ($node->args === [] || !$node->args[0] instanceof Arg || !$node->args[0]->value instanceof Array_) {
            return null;
        }
        $argName = $node->args[0]->name;
        if ($argName instanceof Identifier && $argName->name !== 'options') {
            return null;
        }
        $args = $node->getArgs();
        if ($className === SymfonyClass::SYMFONY_VALIDATOR_CONSTRAINTS_COLLECTION && $args[0]->value instanceof Array_) {
            if ($args[0]->name instanceof Identifier) {
                return null;
            }
            $args[0]->name = new Identifier('fields');
            foreach ($args as $key => $arg) {
                if (!$arg->name instanceof Identifier) {
                    continue;
                }
                if ($arg->name->toString() !== 'allowExtraFields') {
                    continue;
                }
                if (!$this->valueResolver->isFalse($arg->value)) {
                    continue;
                }
                unset($args[$key]);
            }
            $node->args = array_values($args);
            return $node;
        }
        $array = $node->args[0]->value;
        $namedArgs = [];
        $oldTokens = $this->getFile()->getOldTokens();
        foreach ($array->items as $item) {
            if (!$item instanceof ArrayItem) {
                continue;
            }
            if (!$item->key instanceof Expr) {
                // handle nested array
                if ($item->value instanceof New_) {
                    return null;
                }
                continue;
            }
            $keyValue = $this->valueResolver->getValue($item->key);
            if (!is_string($keyValue)) {
                continue;
            }
            $lastTokenKey = $item->key->getEndTokenPos();
            $startTokenValue = $item->value->getStartTokenPos();
            while ($lastTokenKey < $startTokenValue) {
                ++$lastTokenKey;
                if (!isset($oldTokens[$lastTokenKey])) {
                    break;
                }
                $token = $oldTokens[$lastTokenKey];
                if ($token->is([\T_DOC_COMMENT, \T_COMMENT])) {
                    return null;
                }
            }
            $argValue = $item->value;
            // the "groups" constructor argument is typed as array, so a scalar option must be wrapped
            if ($keyValue === 'groups' && !$argValue instanceof Array_) {
                $argValue = new Array_([new ArrayItem($argValue)]);
            }
            $arg = new Arg($argValue);
            $arg->name = new Identifier($keyValue);
            $namedArgs[] = $arg;
        }
        if ($namedArgs === []) {
            return null;
        }
        // keep named arguments passed next to the options array
        $namedArgNames = array_map(static fn(Arg $arg): string => (string) $arg->name, $namedArgs);
        foreach (array_slice($args, 1) as $arg) {
            if (!$arg->name instanceof Identifier || $arg->unpack) {
                return null;
            }
            if (in_array($arg->name->toString(), $namedArgNames, \true)) {
                return null;
            }
            $namedArgs[] = $arg;
        }
        $node->args = $namedArgs;
        return $node;
    }
}
