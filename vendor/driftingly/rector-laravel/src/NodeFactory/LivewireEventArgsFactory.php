<?php

declare (strict_types=1);
namespace RectorLaravel\NodeFactory;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
final class LivewireEventArgsFactory
{
    /**
     * @return Arg[]|null
     */
    public function createFromArray(Array_ $array): ?array
    {
        $args = [];
        foreach ($array->items as $item) {
            if ($item->byRef || !$item->key instanceof String_) {
                return null;
            }
            $name = $item->key->value;
            // "event" is the first parameter of dispatch() and assertDispatched()
            if ($name === 'event' || isset($args[$name]) || preg_match('/^[a-zA-Z_]\w*$/', $name) !== 1) {
                return null;
            }
            $args[$name] = new Arg($item->value, \false, \false, [], new Identifier($name));
        }
        return array_values($args);
    }
}
