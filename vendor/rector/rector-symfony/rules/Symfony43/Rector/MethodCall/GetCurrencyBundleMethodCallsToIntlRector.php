<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony43\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\Symfony\ValueObject\IntlBundleClassToNewClass;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://symfony.com/blog/new-in-symfony-4-3-simpler-access-to-intl-data
 * @changelog https://github.com/symfony/symfony/pull/28846
 *
 * @see \Rector\Symfony\Tests\Symfony43\Rector\MethodCall\GetCurrencyBundleMethodCallsToIntlRector\GetCurrencyBundleMethodCallsToIntlRectorTest
 */
final class GetCurrencyBundleMethodCallsToIntlRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var IntlBundleClassToNewClass[]
     */
    private array $intlBundleClassesToNewClasses = [];
    /**
     * @var string[]
     */
    private array $oldMethodNames = [];
    public function __construct()
    {
        $this->intlBundleClassesToNewClasses[] = new IntlBundleClassToNewClass('Symfony\Component\Intl\ResourceBundle\LanguageBundleInterface', 'Symfony\Component\Intl\Languages', ['getLanguageNames' => 'getNames', 'getLanguageName' => 'getName']);
        $this->intlBundleClassesToNewClasses[] = new IntlBundleClassToNewClass('Symfony\Component\Intl\ResourceBundle\RegionBundleInterface', 'Symfony\Component\Intl\Countries', ['getCountryNames' => 'getNames', 'getCountryName' => 'getName']);
        $this->intlBundleClassesToNewClasses[] = new IntlBundleClassToNewClass('Symfony\Component\Intl\ResourceBundle\CurrencyBundleInterface', 'Symfony\Component\Intl\Currencies', ['getCurrencyNames' => 'getNames', 'getCurrencyName' => 'getName', 'getCurrencySymbol' => 'getSymbol', 'getFractionDigits' => 'getFractionDigits']);
        foreach ($this->intlBundleClassesToNewClasses as $intlBundleClassToNewClass) {
            foreach (array_keys($intlBundleClassToNewClass->getOldToNewMethods()) as $oldMethodName) {
                $this->oldMethodNames[] = $oldMethodName;
            }
        }
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/intl', '>=4.3 <7.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Intl static bundle method were changed to direct static calls', [new CodeSample(<<<'CODE_SAMPLE'
$currencyBundle = \Symfony\Component\Intl\Intl::getCurrencyBundle();

$currencyNames = $currencyBundle->getCurrencyNames();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$currencyNames = \Symfony\Component\Intl\Currencies::getNames();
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
    public function refactor(Node $node): ?StaticCall
    {
        // cheap name check first - a non-matching call bails before any type inference
        if (!$this->isNames($node->name, $this->oldMethodNames)) {
            return null;
        }
        foreach ($this->intlBundleClassesToNewClasses as $intlBundleClassToNewClass) {
            if (!$this->isObjectType($node->var, new ObjectType($intlBundleClassToNewClass->getOldClass()))) {
                continue;
            }
            foreach ($intlBundleClassToNewClass->getOldToNewMethods() as $oldMethodName => $newMethodName) {
                if (!$this->isName($node->name, $oldMethodName)) {
                    continue;
                }
                $currenciesFullyQualified = new FullyQualified($intlBundleClassToNewClass->getNewClass());
                return new StaticCall($currenciesFullyQualified, $newMethodName, $node->args);
            }
        }
        return null;
    }
}
