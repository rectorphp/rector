<?php

declare (strict_types=1);
namespace Rector\Console\Command;

use RectorPrefix202612\Entropy\Console\Contract\CommandInterface;
use RectorPrefix202612\Nette\Utils\Json;
use Rector\Configuration\ConfigDumper;
use Rector\Console\ExitCode;
/**
 * @see \Rector\Tests\Configuration\ConfigDumperTest
 */
final class DumpConfigCommand implements CommandInterface
{
    /**
     * @readonly
     */
    private ConfigDumper $configDumper;
    public function __construct(ConfigDumper $configDumper)
    {
        $this->configDumper = $configDumper;
    }
    public function getName(): string
    {
        return 'dump-config';
    }
    public function getDescription(): string
    {
        return 'Dump the resolved configuration (paths, rules with configuration, skips) as JSON';
    }
    /**
     * @param string $config Path to config file, read by the container before the command runs
     *
     * @option $config -c
     *
     * @api invoked via reflection by the Entropy console application
     *
     * @return ExitCode::*
     */
    public function run(string $config = ''): int
    {
        echo Json::encode($this->configDumper->dump(), \true) . \PHP_EOL;
        return ExitCode::SUCCESS;
    }
}
