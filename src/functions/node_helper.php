<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use RectorPrefix202612\Entropy\Console\Output\OutputColorizer;
use RectorPrefix202612\Entropy\Console\Output\OutputPrinter;
use PhpParser\Node;
use PhpParser\PrettyPrinter\Standard;
use Rector\PhpParser\Node\FileNode;
use Rector\Util\NodePrinter;
if (!\function_exists('print_node')) {
    /**
     * @param Node|Node[] $node
     */
    function print_node($node): void
    {
        $standard = new Standard();
        $nodes = \is_array($node) ? $node : [$node];
        if ($nodes[0] instanceof FileNode) {
            $nodes = $nodes[0]->stmts;
        }
        foreach ($nodes as $node) {
            $printedContent = $standard->prettyPrint([$node]);
            \var_dump($printedContent);
        }
    }
}
if (!\function_exists('dump_node')) {
    /**
     * @param Node|Node[] $node
     */
    function dump_node($node): void
    {
        $outputPrinter = new OutputPrinter(new OutputColorizer());
        // print even in tests, where output is silent by default
        $outputPrinter->setSilent(\false);
        $outputPrinter->newline();
        $nodePrinter = new NodePrinter($outputPrinter);
        $nodePrinter->printNodes($node);
    }
}
