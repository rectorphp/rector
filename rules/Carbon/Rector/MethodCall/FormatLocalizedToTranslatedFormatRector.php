<?php

declare (strict_types=1);
namespace Rector\Carbon\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\ObjectType;
use Rector\Carbon\Enum\CarbonClassName;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Tests\Carbon\Rector\MethodCall\FormatLocalizedToTranslatedFormatRector\FormatLocalizedToTranslatedFormatRectorTest
 */
final class FormatLocalizedToTranslatedFormatRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * Conversions without an exact date() match, e.g. %c, %x, %X or %j, are left out on purpose
     *
     * @see https://www.php.net/manual/en/function.strftime.php
     * @see https://www.php.net/manual/en/datetime.format.php
     *
     * @var array<string, string>
     */
    private const STRFTIME_TO_DATE_FORMAT = [
        // day
        'a' => 'D',
        'A' => 'l',
        'd' => 'd',
        'e' => 'j',
        'u' => 'N',
        'w' => 'w',
        // week
        'V' => 'W',
        'G' => 'o',
        // month
        'b' => 'M',
        'h' => 'M',
        'B' => 'F',
        'm' => 'm',
        // year
        'y' => 'y',
        'Y' => 'Y',
        // time
        'H' => 'H',
        'k' => 'G',
        'I' => 'h',
        'l' => 'g',
        'M' => 'i',
        'S' => 's',
        'p' => 'A',
        'P' => 'a',
        'R' => 'H:i',
        'T' => 'H:i:s',
        'z' => 'O',
        'Z' => 'T',
        // date and time
        'D' => 'm/d/y',
        'F' => 'Y-m-d',
        's' => 'U',
        '%' => '%',
    ];
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change `formatLocalized()` removed in Carbon 3 to `translatedFormat()`, that uses the Carbon locale instead of `setlocale()`', [new CodeSample(<<<'CODE_SAMPLE'
use Carbon\CarbonInterface;

final class SomeClass
{
    public function run(CarbonInterface $date)
    {
        return $date->formatLocalized('%A %d %B %Y');
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Carbon\CarbonInterface;

final class SomeClass
{
    public function run(CarbonInterface $date)
    {
        return $date->translatedFormat('l d F Y');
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
        return [MethodCall::class, NullsafeMethodCall::class];
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('nesbot/carbon', '>=3.0');
    }
    /**
     * @param MethodCall|NullsafeMethodCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isName($node->name, 'formatLocalized')) {
            return null;
        }
        $firstArg = $node->getRawArgs()[0] ?? null;
        if (!$firstArg instanceof Arg || !$firstArg->value instanceof String_) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType(CarbonClassName::CARBON_INTERFACE))) {
            return null;
        }
        $dateFormat = $this->createDateFormat($firstArg->value->value);
        if ($dateFormat === null) {
            return null;
        }
        $node->name = new Identifier('translatedFormat');
        $firstArg->value = new String_($dateFormat);
        return $node;
    }
    private function createDateFormat(string $strftimeFormat): ?string
    {
        // split to "%A" conversions and single characters
        preg_match_all('#%.?|[^%]#su', $strftimeFormat, $matches);
        $dateFormat = '';
        foreach ($matches[0] as $token) {
            if ($token[0] === '%') {
                $datePart = self::STRFTIME_TO_DATE_FORMAT[substr($token, 1)] ?? null;
                if ($datePart === null) {
                    return null;
                }
                $dateFormat .= $datePart;
                continue;
            }
            // plain letters have a meaning in date(), escape them
            $dateFormat .= preg_match('#^[a-zA-Z\\\\]$#', $token) === 1 ? '\\' . $token : $token;
        }
        return $dateFormat;
    }
}
