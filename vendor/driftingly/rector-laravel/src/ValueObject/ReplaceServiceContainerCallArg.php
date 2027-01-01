<?php

declare (strict_types=1);
namespace RectorLaravel\ValueObject;

use PhpParser\Node\Expr\ClassConstFetch;
final class ReplaceServiceContainerCallArg
{
    /**
     * @readonly
     * @var ClassConstFetch|string
     */
    private $oldService;
    /**
     * @readonly
     * @var ClassConstFetch|string
     */
    private $newService;
    /**
     * @param ClassConstFetch|string $oldService
     * @param ClassConstFetch|string $newService
     */
    public function __construct($oldService, $newService)
    {
        $this->oldService = $oldService;
        $this->newService = $newService;
    }
    /**
     * @return ClassConstFetch|string
     */
    public function getOldService()
    {
        return $this->oldService;
    }
    /**
     * @return ClassConstFetch|string
     */
    public function getNewService()
    {
        return $this->newService;
    }
}
