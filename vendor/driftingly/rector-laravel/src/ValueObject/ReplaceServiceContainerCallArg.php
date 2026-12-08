<?php

declare (strict_types=1);
namespace RectorLaravel\ValueObject;

use PhpParser\Node\Expr\ClassConstFetch;
final class ReplaceServiceContainerCallArg
{
    /**
     * @readonly
     * @var \PhpParser\Node\Expr\ClassConstFetch|string
     */
    private $oldService;
    /**
     * @readonly
     * @var \PhpParser\Node\Expr\ClassConstFetch|string
     */
    private $newService;
    /**
     * @param \PhpParser\Node\Expr\ClassConstFetch|string $oldService
     * @param \PhpParser\Node\Expr\ClassConstFetch|string $newService
     */
    public function __construct($oldService, $newService)
    {
        $this->oldService = $oldService;
        $this->newService = $newService;
    }
    /**
     * @return \PhpParser\Node\Expr\ClassConstFetch|string
     */
    public function getOldService()
    {
        return $this->oldService;
    }
    /**
     * @return \PhpParser\Node\Expr\ClassConstFetch|string
     */
    public function getNewService()
    {
        return $this->newService;
    }
}
