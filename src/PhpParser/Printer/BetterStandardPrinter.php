<?php

declare (strict_types=1);
namespace Rector\PhpParser\Printer;

use RectorPrefix202612\Nette\Utils\Strings;
use PhpParser\Comment;
use PhpParser\Internal\TokenStream;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Pipe;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\InlineHTML;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\Use_;
use PhpParser\PrettyPrinter\Standard;
use PhpParser\Token;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\FileNode;
use Rector\Util\Reflection\PrivatesAccessor;
/**
 * @see \Rector\Tests\PhpParser\Printer\BetterStandardPrinterTest
 */
final class BetterStandardPrinter extends Standard
{
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private PrivatesAccessor $privatesAccessor;
    /**
     * Same as php-parser default tab width, used to compute original indent level
     * @var int
     */
    private const TAB_WIDTH = 4;
    /**
     * Remove extra spaces before new Nop_ nodes
     * @see https://regex101.com/r/iSvroO/1
     * @var string
     */
    private const EXTRA_SPACE_BEFORE_NOP_REGEX = '#^[ \t]+$#m';
    /**
     * php-parser cannot emptying a node list, it falls back to a full reprint of the parent node
     * and drops blank lines between its statements; these keyword tokens let us cut just the
     * emptied clause instead, e.g. the "implements" of a class that loses its last interface
     *
     * @var array<string, int>
     */
    private const EMPTIED_LIST_KEYWORD_TOKENS = [Class_::class . '->implements' => \T_IMPLEMENTS, Enum_::class . '->implements' => \T_IMPLEMENTS, Interface_::class . '->extends' => \T_EXTENDS];
    private ?Use_ $useBeforeBlankLine = null;
    public function __construct(ExprAnalyzer $exprAnalyzer, PrivatesAccessor $privatesAccessor)
    {
        $this->exprAnalyzer = $exprAnalyzer;
        $this->privatesAccessor = $privatesAccessor;
        parent::__construct();
    }
    /**
     * @param Node[] $stmts
     * @param Node[] $origStmts
     * @param mixed[] $origTokens
     */
    public function printFormatPreserving(array $stmts, array $origStmts, array $origTokens): string
    {
        $newStmts = $this->unwrapFileNode($stmts);
        $origStmts = $this->unwrapFileNode($origStmts);
        $content = parent::printFormatPreserving($newStmts, $origStmts, $origTokens);
        // add new line in case of added stmts
        if (count($newStmts) !== count($origStmts) && substr_compare($content, "\n", -strlen("\n")) !== 0) {
            $content .= $this->nl;
        }
        return $content;
    }
    /**
     * @param Node|Node[]|null $node
     */
    public function print($node): string
    {
        $node ??= [];
        if (!is_array($node)) {
            $node = [$node];
        }
        $node = $this->unwrapFileNode($node);
        return $this->prettyPrint($node);
    }
    /**
     * @param Node[] $stmts
     */
    public function prettyPrintFile(array $stmts): string
    {
        // to keep indexes from 0
        $stmts = array_values($stmts);
        return parent::prettyPrintFile($stmts) . \PHP_EOL;
    }
    /**
     * Use for standalone InterpolatedStringPart printing, that is not support by php-parser natively.
     * Used e.g. in \Rector\PhpParser\Comparing\NodeComparator::printWithoutComments
     */
    protected function pInterpolatedStringPart(InterpolatedStringPart $interpolatedStringPart): string
    {
        return $interpolatedStringPart->value;
    }
    protected function p(Node $node, int $precedence = self::MAX_PRECEDENCE, int $lhsPrecedence = self::MAX_PRECEDENCE, bool $parentFormatPreserved = \false): string
    {
        // remove once its fixed in php-parser, https://github.com/nikic/PHP-Parser/pull/1126
        if ($node instanceof CallLike) {
            $this->cleanVariadicPlaceHolderTrailingComma($node);
        } else {
            $this->wrapBinaryOpWithBrackets($node);
        }
        if ($this->isReusedTernaryInTighterContext($node, $precedence)) {
            return '(' . parent::p($node) . ')';
        }
        $content = parent::p($node, $precedence, $lhsPrecedence, $parentFormatPreserved);
        if ($node->getAttribute(AttributeKey::WRAPPED_IN_PARENTHESES)) {
            return '(' . $content . ')';
        }
        return $content;
    }
    protected function pExpr_ArrowFunction(ArrowFunction $arrowFunction, int $precedence, int $lhsPrecedence): string
    {
        if (!$arrowFunction->hasAttribute(AttributeKey::COMMENTS)) {
            return parent::pExpr_ArrowFunction($arrowFunction, $precedence, $lhsPrecedence);
        }
        $expr = $arrowFunction->expr;
        /** @var Comment[] $comments */
        $comments = $expr->getAttribute(AttributeKey::COMMENTS) ?? [];
        if ($comments === []) {
            return parent::pExpr_ArrowFunction($arrowFunction, $precedence, $lhsPrecedence);
        }
        $isMaxPrecedence = $precedence === self::MAX_PRECEDENCE;
        $isNewLineAndIndent = $arrowFunction->getAttribute(AttributeKey::IS_ARG_VALUE) === \true;
        $indent = $this->resolveIndentSpaces($isMaxPrecedence);
        $text = $isMaxPrecedence ? '' : "\n" . $indent;
        if ($isNewLineAndIndent) {
            $indent = $this->resolveIndentSpaces();
            $text = "\n" . $indent;
        }
        foreach ($comments as $key => $comment) {
            $commentText = $key > 0 ? $indent . $comment->getText() : $comment->getText();
            $text .= $commentText . "\n";
        }
        return $text . $indent . parent::pExpr_ArrowFunction($arrowFunction, $precedence, $lhsPrecedence);
    }
    /**
     * This allows to use both spaces and tabs vs. original space-only
     */
    protected function setIndentLevel(int $level): void
    {
        $level = max($level, 0);
        $this->indentLevel = $level;
        $this->nl = "\n" . $this->resolveIndentString($level);
    }
    /**
     * This allows to use both spaces and tabs vs. original space-only
     */
    protected function indent(): void
    {
        $indentSize = SimpleParameterProvider::provideIntParameter(Option::INDENT_SIZE);
        $this->indentLevel += $this->resolveIndentWidth();
        $this->nl .= str_repeat($this->getIndentCharacter(), $indentSize);
    }
    /**
     * This allows to use both spaces and tabs vs. original space-only
     */
    protected function outdent(): void
    {
        $indentWidth = $this->resolveIndentWidth();
        assert($this->indentLevel >= $indentWidth);
        $this->setIndentLevel($this->indentLevel - $indentWidth);
    }
    /**
     * @param mixed[] $nodes
     * @param mixed[] $origNodes
     */
    protected function pArray(array $nodes, array $origNodes, int &$pos, int $indentAdjustment, string $parentNodeClass, string $subNodeName, ?int $fixup): ?string
    {
        $startPos = $pos;
        // only the top level lists hold use imports
        if ($subNodeName === 'stmts' && in_array($parentNodeClass, ['File', Namespace_::class], \true)) {
            $this->useBeforeBlankLine = $this->matchUseWithLostBlankLine($nodes, $origNodes);
        }
        if ($subNodeName === 'params' && $this->origTokens instanceof TokenStream) {
            /** @var Param[] $nodes */
            $bodyStartPos = $this->resolveNewlinedParamsBodyStartPos($this->origTokens, $nodes, $origNodes);
            if ($bodyStartPos !== null) {
                $openParenthesisPos = $this->origTokens->findRight($startPos, '(');
                $pos = $bodyStartPos;
                return $this->origTokens->getTokenCode($startPos, $openParenthesisPos + 1, $indentAdjustment) . $this->pCommaSeparatedMultiline($nodes, \true) . $this->nl . ') ';
            }
        }
        $content = parent::pArray($nodes, $origNodes, $pos, $indentAdjustment, $parentNodeClass, $subNodeName, $fixup);
        // arrow functions have no statements to lose blank lines between, attributes drop the emptied "()"
        if ($content === null && in_array($subNodeName, ['params', 'args'], \true) && !in_array($parentNodeClass, [ArrowFunction::class, Attribute::class], \true) && $this->origTokens instanceof TokenStream) {
            $parenthesesPos = $this->resolveEmptiedListParenthesesPos($nodes, $origNodes);
            if ($parenthesesPos !== null) {
                [$openParenthesisPos, $closeParenthesisPos] = $parenthesesPos;
                // keep everything up to "(", continue from ")"
                $pos = $closeParenthesisPos;
                return $this->origTokens->getTokenCode($startPos, $openParenthesisPos + 1, $indentAdjustment);
            }
        }
        if ($content === null) {
            $cutToPos = $this->resolveEmptiedNodeListEndPos($nodes, $origNodes, $startPos, $parentNodeClass, $subNodeName);
            if ($cutToPos === null) {
                // restore the position possibly advanced by the parent before falling back
                $pos = $startPos;
                return null;
            }
            // drop the whole clause: whitespace + keyword + type list
            $pos = $cutToPos;
            return '';
        }
        if (!$this->containsNop($nodes)) {
            return $content;
        }
        return Strings::replace($content, self::EXTRA_SPACE_BEFORE_NOP_REGEX);
    }
    /**
     * php-parser does not know how to insert attribute args, so it reprints them all on a single line
     */
    protected function initializeListInsertionMap(): void
    {
        parent::initializeListInsertionMap();
        $this->listInsertionMap[Attribute::class . '->args'] = ', ';
    }
    protected function pStmt_Use(Use_ $use): string
    {
        $content = parent::pStmt_Use($use);
        return $use === $this->useBeforeBlankLine ? $content . $this->nl : $content;
    }
    /**
     * When all the original use imports are removed, php-parser drops the blank line after them as well.
     * Returns the last new use import, that should be followed by it.
     *
     * @param mixed[] $nodes
     * @param mixed[] $origNodes
     */
    private function matchUseWithLostBlankLine(array $nodes, array $origNodes): ?Use_
    {
        $previousNode = null;
        foreach (array_values($nodes) as $position => $node) {
            if (!$node instanceof Node) {
                return null;
            }
            $origPosition = array_search($node->getAttribute(AttributeKey::ORIGINAL_NODE), $origNodes, \true);
            if ($origPosition === \false) {
                $previousNode = $node;
                continue;
            }
            // same count of removed and added nodes is printed as a replace, that keeps the blank line
            if ($origPosition === 0 || $origPosition === $position) {
                return null;
            }
            if ($node instanceof Use_ || $node instanceof GroupUse) {
                return null;
            }
            return $previousNode instanceof Use_ ? $previousNode : null;
        }
        return null;
    }
    /**
     * php-parser bails on emptying a node list, which forces the parent node to be fully reprinted
     * and loses blank lines between statements; when the whole list is removed we can instead cut
     * just the emptied clause (keyword + types) and keep the rest format-preserved
     *
     * Returns the token position right after the removed clause, or null when not handled.
     *
     * @param mixed[] $nodes
     * @param array<int, mixed> $origNodes
     */
    private function resolveEmptiedNodeListEndPos(array $nodes, array $origNodes, int $startPos, string $parentNodeClass, string $subNodeName): ?int
    {
        // only the "whole list removed" case is handled here
        if ($nodes !== [] || $origNodes === []) {
            return null;
        }
        if (!$this->origTokens instanceof TokenStream) {
            return null;
        }
        $keywordToken = self::EMPTIED_LIST_KEYWORD_TOKENS[$parentNodeClass . '->' . $subNodeName] ?? null;
        if ($keywordToken === null) {
            return null;
        }
        $firstOrigNode = $origNodes[0];
        $lastOrigNode = $origNodes[count($origNodes) - 1];
        if (!$firstOrigNode instanceof Node || !$lastOrigNode instanceof Node) {
            return null;
        }
        $firstStartPos = $firstOrigNode->getStartTokenPos();
        $lastEndPos = $lastOrigNode->getEndTokenPos();
        if ($firstStartPos < 0 || $lastEndPos < 0) {
            return null;
        }
        // the keyword must sit between the previous sub-node and the removed list
        if (!$this->origTokens->haveTokenInRange($startPos, $firstStartPos, $keywordToken)) {
            return null;
        }
        // bail on php tags in the removed range to avoid dropping them
        if ($this->origTokens->haveTagInRange($startPos, $lastEndPos + 1)) {
            return null;
        }
        return $lastEndPos + 1;
    }
    /**
     * php-parser bails on removing all params or args, which reprints the whole function or call
     * and loses blank lines between its statements or newlines in a method chain; cut just the list between the parentheses instead
     *
     * @param mixed[] $nodes
     * @param array<int, mixed> $origNodes
     * @return array{int, int}|null
     */
    private function resolveEmptiedListParenthesesPos(array $nodes, array $origNodes): ?array
    {
        if ($nodes !== [] || $origNodes === []) {
            return null;
        }
        if (!$this->origTokens instanceof TokenStream) {
            return null;
        }
        $firstOrigNode = $origNodes[0];
        $lastOrigNode = $origNodes[count($origNodes) - 1];
        if (!($firstOrigNode instanceof Param || $firstOrigNode instanceof Arg) || !($lastOrigNode instanceof Param || $lastOrigNode instanceof Arg)) {
            return null;
        }
        $firstStartPos = $firstOrigNode->getStartTokenPos();
        $lastEndPos = $lastOrigNode->getEndTokenPos();
        if ($firstStartPos < 0 || $lastEndPos < 0) {
            return null;
        }
        if (!$this->origTokens->haveTokenImmediatelyBefore($firstStartPos, '(')) {
            return null;
        }
        $closeParenthesisPos = $this->origTokens->findRight($lastEndPos + 1, ')');
        if ($closeParenthesisPos < 0) {
            return null;
        }
        // only whitespace, comments or a trailing comma may sit between the last item and ")"
        $afterLastPos = $this->origTokens->skipRightWhitespace($lastEndPos + 1);
        if ($afterLastPos !== $closeParenthesisPos && (!$this->origTokens->haveTokenImmediatelyBefore($afterLastPos + 1, ',') || !$this->origTokens->haveTokenImmediatelyAfter($afterLastPos, ')'))) {
            return null;
        }
        if ($this->origTokens->haveTagInRange($firstStartPos, $closeParenthesisPos)) {
            return null;
        }
        return [$this->origTokens->skipLeftWhitespace($firstStartPos - 1), $closeParenthesisPos];
    }
    /**
     * Do not add "()" on Expressions
     * @see https://github.com/rectorphp/rector/pull/401#discussion_r181487199
     */
    protected function pExpr_Yield(Yield_ $yield, int $precedence, int $lhsPrecedence): string
    {
        if (!$yield->value instanceof Expr) {
            return 'yield';
        }
        // brackets are needed only in case of assign, @see https://www.php.net/manual/en/language.generators.syntax.php
        $shouldAddBrackets = (bool) $yield->getAttribute(AttributeKey::IS_ASSIGNED_TO);
        return sprintf('%syield %s%s%s', $shouldAddBrackets ? '(' : '', $yield->key instanceof Expr ? $this->p($yield->key) . ' => ' : '', $this->p($yield->value), $shouldAddBrackets ? ')' : '');
    }
    /**
     * Print new lined array items when newlined_array_print is set to true
     */
    protected function pExpr_Array(Array_ $array): string
    {
        if ($array->getAttribute(AttributeKey::NEWLINED_ARRAY_PRINT) === \true) {
            $printedArray = '[';
            $printedArray .= $this->pCommaSeparatedMultiline($array->items, \true);
            return $printedArray . ($this->nl . ']');
        }
        return parent::pExpr_Array($array);
    }
    /**
     * Keep opening brace next to the closing parenthesis when newlined_params_print is set to true
     * @see https://www.php-fig.org/psr/psr-12/#44-methods-and-functions
     */
    protected function pStmt_ClassMethod(ClassMethod $classMethod): string
    {
        if ($classMethod->stmts === null || !$this->hasNewlinedParams($classMethod->params)) {
            return parent::pStmt_ClassMethod($classMethod);
        }
        return $this->pAttrGroups($classMethod->attrGroups) . $this->pModifiers($classMethod->flags) . 'function ' . ($classMethod->byRef ? '&' : '') . $classMethod->name . '(' . $this->pParams($classMethod->params) . ')' . ($classMethod->returnType instanceof Node ? ': ' . $this->p($classMethod->returnType) : '') . ' {' . $this->pStmts($classMethod->stmts) . $this->nl . '}';
    }
    /**
     * Print params one per line when newlined_params_print is set to true
     *
     * @param Param[] $params
     */
    protected function pParams(array $params): string
    {
        if ($this->hasNewlinedParams($params)) {
            return $this->pCommaSeparatedMultiline($params, \true) . $this->nl;
        }
        return parent::pParams($params);
    }
    protected function pExpr_BinaryOp_Pipe(Pipe $node, int $precedence, int $lhsPrecedence): string
    {
        return $this->pInfixOp(Pipe::class, $node->left, "\n" . $this->resolveIndentSpaces() . '|> ', $node->right, $precedence, $lhsPrecedence);
    }
    /**
     * Fixes escaping of regular patterns
     */
    protected function pScalar_String(String_ $string): string
    {
        if ($string->getAttribute(AttributeKey::DOC_INDENTATION) === '__REMOVED__') {
            $content = parent::pScalar_String($string);
            return $this->cleanStartIndentationOnHeredocNowDoc($content);
        }
        $isRegularPattern = (bool) $string->getAttribute(AttributeKey::IS_REGULAR_PATTERN, \false);
        if (!$isRegularPattern) {
            return parent::pScalar_String($string);
        }
        $kind = $string->getAttribute(AttributeKey::KIND, String_::KIND_SINGLE_QUOTED);
        if ($kind === String_::KIND_DOUBLE_QUOTED) {
            return '"' . $string->value . '"';
        }
        if ($kind === String_::KIND_SINGLE_QUOTED) {
            return "'" . $string->value . "'";
        }
        return parent::pScalar_String($string);
    }
    /**
     * It remove all spaces extra to parent
     */
    protected function pStmt_Declare(Declare_ $declare): string
    {
        $declareString = parent::pStmt_Declare($declare);
        return Strings::replace($declareString, '#\s+#');
    }
    /**
     * Used in rector-downgrade-php
     */
    protected function pScalar_InterpolatedString(InterpolatedString $interpolatedString): string
    {
        $content = parent::pScalar_InterpolatedString($interpolatedString);
        if ($interpolatedString->getAttribute(AttributeKey::DOC_INDENTATION) === '__REMOVED__') {
            return $this->cleanStartIndentationOnHeredocNowDoc($content);
        }
        return $content;
    }
    protected function pExpr_MethodCall(MethodCall $methodCall): string
    {
        if (!$methodCall->var instanceof CallLike) {
            return parent::pExpr_MethodCall($methodCall);
        }
        $globalFlag = SimpleParameterProvider::provideBoolParameter(Option::NEW_LINE_ON_FLUENT_CALL);
        $perNodeFlag = (bool) $methodCall->getAttribute(AttributeKey::NEWLINE_ON_FLUENT_CALL, \false);
        if ($globalFlag === \false && $perNodeFlag === \false) {
            return parent::pExpr_MethodCall($methodCall);
        }
        foreach ($methodCall->args as $arg) {
            if (!$arg instanceof Arg) {
                continue;
            }
            $arg->value->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        }
        $printedCall = $this->pDereferenceLhs($methodCall->var) . "\n" . $this->resolveIndentSpaces() . '->' . $this->pObjectProperty($methodCall->name);
        // the call sits one level deeper than the statement, so its multi-line arguments do too
        $this->indent();
        $printedArgs = $this->pMaybeMultiline($methodCall->args);
        $this->outdent();
        return $printedCall . '(' . $printedArgs . ')';
    }
    protected function pInfixOp(string $class, Node $leftNode, string $operatorString, Node $rightNode, int $precedence, int $lhsPrecedence): string
    {
        $this->wrapAssign($leftNode, $rightNode);
        return parent::pInfixOp($class, $leftNode, $operatorString, $rightNode, $precedence, $lhsPrecedence);
    }
    protected function pExpr_Instanceof(Instanceof_ $instanceof, int $precedence, int $lhsPrecedence): string
    {
        $this->wrapAssign($instanceof->expr, $instanceof->class);
        return parent::pExpr_Instanceof($instanceof, $precedence, $lhsPrecedence);
    }
    /**
     * @todo remove once https://github.com/nikic/PHP-Parser/pull/1125 is merged and released
     */
    private function cleanVariadicPlaceHolderTrailingComma(CallLike $callLike): void
    {
        $originalNode = $callLike->getAttribute(AttributeKey::ORIGINAL_NODE);
        if (!$originalNode instanceof CallLike) {
            return;
        }
        if ($originalNode->isFirstClassCallable()) {
            return;
        }
        if (!$callLike->isFirstClassCallable()) {
            return;
        }
        if (!$this->origTokens instanceof TokenStream) {
            return;
        }
        /** @var Token[] $tokens */
        $tokens = $this->privatesAccessor->getPrivateProperty($this->origTokens, 'tokens');
        $iteration = 1;
        while (isset($tokens[$callLike->getEndTokenPos() - $iteration])) {
            $text = trim((string) $tokens[$callLike->getEndTokenPos() - $iteration]->text);
            if (in_array($text, [')', ''], \true)) {
                ++$iteration;
                continue;
            }
            if ($text === ',') {
                $tokens[$callLike->getEndTokenPos() - $iteration]->text = '';
            }
            break;
        }
    }
    private function wrapBinaryOpWithBrackets(Node $node): void
    {
        if ($this->exprAnalyzer->isExprWithExprPropertyWrappable($node)) {
            $node->expr->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        }
        if (!$node instanceof BinaryOp) {
            return;
        }
        if ($node->getAttribute(AttributeKey::ORIGINAL_NODE) instanceof Node) {
            return;
        }
        if ($node->left instanceof Assign && $this->origTokens instanceof TokenStream) {
            if ($this->origTokens->haveParens($node->left->getStartTokenPos(), $node->left->getEndTokenPos())) {
                $node->left->setAttribute(AttributeKey::WRAPPED_IN_PARENTHESES, \true);
            } else {
                $node->left->setAttribute(AttributeKey::ORIGINAL_NODE, null);
            }
        }
        if ($node->right instanceof Assign && $this->origTokens instanceof TokenStream) {
            $node->right->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        }
        // boolean operators (&&, ||) bind tighter than the logical ones (and, or); when
        // LogicalToBooleanRector swaps them, operands with lower precedence must be reprinted
        // so the pretty-printer re-adds the parentheses that keep the original semantics
        if ($node instanceof BooleanAnd || $node instanceof BooleanOr) {
            $this->reprintLowerPrecedenceOperand($node->left);
            $this->reprintLowerPrecedenceOperand($node->right);
        }
        if ($node->left instanceof BinaryOp && $node->left->getAttribute(AttributeKey::ORIGINAL_NODE) instanceof Node) {
            $this->keepTernaryOperandParentheses($node->left);
            $node->left->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        }
        if ($node->right instanceof BinaryOp && $node->right->getAttribute(AttributeKey::ORIGINAL_NODE) instanceof Node) {
            $this->keepTernaryOperandParentheses($node->right);
            $node->right->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        }
    }
    /**
     * A reused ternary is printed with its original tokens, so php-parser skips the parentheses its new parent needs
     */
    private function isReusedTernaryInTighterContext(Node $node, int $precedence): bool
    {
        if (!$node instanceof Ternary || !$this->origTokens instanceof TokenStream) {
            return \false;
        }
        if (!$node->getAttribute(AttributeKey::ORIGINAL_NODE) instanceof Node) {
            return \false;
        }
        // parentheses are added by the attribute
        if ($node->getAttribute(AttributeKey::WRAPPED_IN_PARENTHESES)) {
            return \false;
        }
        return $this->precedenceMap[Ternary::class][0] >= $precedence;
    }
    /**
     * The binary op is about to be reprinted, while its unchanged ternary operand is still format-preserved,
     * which prints it without its original parentheses
     *
     * @see https://github.com/rectorphp/rector-src/issues/8910
     */
    private function keepTernaryOperandParentheses(BinaryOp $binaryOp): void
    {
        $originalBinaryOp = $binaryOp->getAttribute(AttributeKey::ORIGINAL_NODE);
        if (!$originalBinaryOp instanceof BinaryOp || !$this->origTokens instanceof TokenStream) {
            return;
        }
        foreach ([$binaryOp->left, $binaryOp->right] as $key => $operand) {
            if (!$operand instanceof Ternary) {
                continue;
            }
            $originalOperand = $key === 0 ? $originalBinaryOp->left : $originalBinaryOp->right;
            if ($operand->getAttribute(AttributeKey::ORIGINAL_NODE) !== $originalOperand) {
                continue;
            }
            if ($this->origTokens->haveParens($operand->getStartTokenPos(), $operand->getEndTokenPos())) {
                $operand->setAttribute(AttributeKey::WRAPPED_IN_PARENTHESES, \true);
            }
        }
    }
    /**
     * @see https://github.com/rectorphp/rector/issues/9800
     */
    private function reprintLowerPrecedenceOperand(Node $node): void
    {
        if (!$node instanceof AssignRef && !$node instanceof AssignOp && !$node instanceof Ternary && !$node instanceof Print_ && !$node instanceof Yield_ && !$node instanceof YieldFrom) {
            return;
        }
        $node->setAttribute(AttributeKey::ORIGINAL_NODE, null);
        // the format-preserving printer keeps yield's precedence parentheses only for the
        // "yield from" and empty "yield" forms; "yield <value>" needs them added explicitly
        if ($node instanceof Yield_ && $node->value instanceof Expr) {
            $node->setAttribute(AttributeKey::WRAPPED_IN_PARENTHESES, \true);
        }
    }
    /**
     * ensure left side is assign and right side is just created
     *
     * @see https://github.com/rectorphp/rector-src/pull/6668
     * @see https://github.com/rectorphp/rector/issues/8980
     * @see https://github.com/rectorphp/rector-src/pull/6653
     */
    private function wrapAssign(Node $leftNode, Node $rightNode): void
    {
        if (($leftNode instanceof Assign || $leftNode instanceof AssignOp) && $leftNode->getStartTokenPos() > 0 && $rightNode->getStartTokenPos() < 0) {
            $leftNode->setAttribute(AttributeKey::WRAPPED_IN_PARENTHESES, \true);
        }
    }
    /**
     * Remove only the indentation added by the printer, leading whitespace inside the string is part of its value
     */
    private function cleanStartIndentationOnHeredocNowDoc(string $content): string
    {
        return str_replace($this->nl, $this->newline, $content);
    }
    private function resolveIndentSpaces(bool $onlyLevel = \false): string
    {
        $indentSize = SimpleParameterProvider::provideIntParameter(Option::INDENT_SIZE);
        if ($onlyLevel) {
            return $this->resolveIndentString($this->indentLevel);
        }
        return $this->resolveIndentString($this->indentLevel) . str_repeat($this->getIndentCharacter(), $indentSize);
    }
    /**
     * Indent level is in columns, same as in php-parser, where a tab counts as TAB_WIDTH
     */
    private function resolveIndentWidth(): int
    {
        $indentSize = SimpleParameterProvider::provideIntParameter(Option::INDENT_SIZE);
        if ($this->getIndentCharacter() === "\t") {
            return $indentSize * self::TAB_WIDTH;
        }
        return $indentSize;
    }
    private function resolveIndentString(int $level): string
    {
        if ($this->getIndentCharacter() === "\t") {
            return str_repeat("\t", intdiv($level, self::TAB_WIDTH)) . str_repeat(' ', $level % self::TAB_WIDTH);
        }
        return str_repeat($this->getIndentCharacter(), $level);
    }
    /**
     * Must be a method to be able to react to changed parameter in tests
     */
    private function getIndentCharacter(): string
    {
        return SimpleParameterProvider::provideStringParameter(Option::INDENT_CHAR, ' ');
    }
    /**
     * @param Node[] $stmts
     * @return Node[]|mixed[]
     */
    private function unwrapFileNode(array $stmts): array
    {
        if (count($stmts) === 1 && $stmts[0] instanceof FileNode) {
            return array_values($stmts[0]->stmts);
        }
        return $stmts;
    }
    /**
     * @param array<Node|null> $nodes Null in case of array destructuring
     */
    private function containsNop(array $nodes): bool
    {
        $hasNop = \false;
        foreach ($nodes as $node) {
            // early false when visited Node is InlineHTML
            if ($node instanceof InlineHTML) {
                return \false;
            }
            // use flag to avoid next is InlineHTML that returns early
            if ($node instanceof Nop) {
                $hasNop = \true;
            }
        }
        return $hasNop;
    }
    /**
     * php-parser keeps the original line of changed params, so a docblock moved to a param would end up inside it.
     * Params with a docblock are printed one per line instead, up to the opening brace of the method body.
     *
     * Returns the token position of the brace, or null when the params keep their original line.
     *
     * @param Param[] $params
     * @param mixed[] $origParams
     */
    private function resolveNewlinedParamsBodyStartPos(TokenStream $tokenStream, array $params, array $origParams): ?int
    {
        if (!$this->hasNewlinedParams($params) || !$this->hasNodeWithComments($params)) {
            return null;
        }
        $lastOrigParam = $origParams[array_key_last($origParams)] ?? null;
        if (!$lastOrigParam instanceof Param) {
            return null;
        }
        $afterParamsPos = $lastOrigParam->getEndTokenPos() + 1;
        $bodyStartPos = $tokenStream->findRight($afterParamsPos, '{');
        // a comment after the last param would get lost
        foreach ([\T_COMMENT, \T_DOC_COMMENT] as $commentToken) {
            if ($tokenStream->haveTokenInRange($afterParamsPos, $bodyStartPos, $commentToken)) {
                return null;
            }
        }
        return $bodyStartPos;
    }
    /**
     * @param Param[] $params
     */
    private function hasNewlinedParams(array $params): bool
    {
        $found = \false;
        foreach ($params as $param) {
            if ($param->getAttribute(AttributeKey::NEWLINED_PARAMS_PRINT) === \true) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
