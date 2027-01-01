<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\ValueObject;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
final class ArgAndFunctionLike
{
    /**
     * @readonly
     */
    private Arg $arg;
    /**
     * @readonly
     * @var ArrowFunction|Closure
     */
    private $functionLike;
    /**
     * @param ArrowFunction|Closure $functionLike
     */
    public function __construct(Arg $arg, $functionLike)
    {
        $this->arg = $arg;
        $this->functionLike = $functionLike;
    }
    public function getArg(): Arg
    {
        return $this->arg;
    }
    /**
     * @return ArrowFunction|Closure
     */
    public function getFunctionLike()
    {
        return $this->functionLike;
    }
}
