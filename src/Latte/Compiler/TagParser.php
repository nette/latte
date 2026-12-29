<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler;

use Latte;
use Latte\CompileException;
use Latte\Compiler\Nodes\Php as Node;
use Latte\Compiler\Nodes\Php\{Expression, ExpressionNode, NameNode, Scalar};
use function count, strlen;
use const PHP_VERSION_ID;


/**
 * Parser for PHP-like expression language used in tags.
 * Based on works by Nikita Popov, Moriyoshi Koizumi and Masato Bito.
 */
final class TagParser
{
	use TagParserData;

	private const
		SchemaExpression = 'e',
		SchemaArguments = 'a',
		SchemaFilters = 'm',
		SchemaForeach = 'f';

	private const SymbolNone = -1;

	public readonly TokenStream $stream;
	public string $text;

	/** @var \SplObjectStorage<Expression\ArrayNode, null> */
	protected \SplObjectStorage $shortArrays;
	private readonly int $offsetDelta;


	/** @param array<int, mixed>  $tokens */
	public function __construct(array $tokens)
	{
		$this->offsetDelta = $tokens[0]->position->offset;
		$tokens = $this->filterTokens($tokens);
		$this->stream = new TokenStream(new \ArrayIterator($tokens));
	}


	/**
	 * Parses PHP-like expression.
	 */
	public function parseExpression(): ExpressionNode
	{
		return $this->parse(self::SchemaExpression, recovery: true);
	}


	/**
	 * Parses optional list of arguments. Named and variadic arguments are also supported.
	 */
	public function parseArguments(): Expression\ArrayNode
	{
		return $this->parse(self::SchemaArguments, recovery: true);
	}


	/**
	 * Parses optional list of filters.
	 */
	public function parseModifier(): Node\ModifierNode
	{
		return $this->isEnd()
			? new Node\ModifierNode([])
			: $this->parse(self::SchemaFilters);
	}


	/**
	 * Parses unquoted string or PHP-like expression.
	 */
	public function parseUnquotedStringOrExpression(bool $colon = true): ExpressionNode
	{
		$position = $this->stream->peek()->position;
		$lexer = new TagLexer;
		$tokens = $lexer->tokenizeUnquotedString($this->text, $position, $colon, $this->offsetDelta);

		if (!$tokens) {
			return $this->parseExpression();
		}

		$parser = new self($tokens);
		$end = $position->offset + strlen($parser->text) - 2; // 2 quotes
		do {
			$this->stream->consume();
		} while ($this->stream->peek()->position->offset < $end);

		return $parser->parseExpression();
	}


	/**
	 * Parses optional type declaration.
	 */
	public function parseType(): ?Node\SuperiorTypeNode
	{
		$kind = [
			Token::Php_Identifier, Token::Php_Constant, Token::Php_Ellipsis, Token::Php_Array, Token::Php_Integer,
			Token::Php_NameFullyQualified, Token::Php_NameQualified, Token::Php_Null, Token::Php_False, Token::Php_FilterPipe,
			'(', ')', '<', '>', '[', ']', '|', '&', '{', '}', ':', ',', '=', '?',
			Token::Php_Sr, // >> in nested generics like array<int, array<string, mixed>>
		];
		$res = null;
		while ($token = $this->stream->tryConsume(...$kind)) {
			$res .= $token->text;
		}

		return $res ? new Node\SuperiorTypeNode($res) : null;
	}


	/**
	 * Parses variables used in foreach.
	 * @return array{?Nodes\Php\ExpressionNode, Nodes\Php\ExpressionNode|Nodes\Php\ListNode, bool}
	 * @internal
	 */
	public function parseForeach(): array
	{
		return $this->parse(self::SchemaForeach);
	}


	/**
	 * Consumes optional token followed by whitespace. Suitable before parseUnquotedStringOrExpression().
	 */
	public function tryConsumeTokenBeforeUnquotedString(string ...$kind): ?Token
	{
		$token = $this->stream->peek();
		return $token->is(...$kind) // is followed by whitespace
			&& $this->stream->peek(1)->position->offset > $token->end->offset
			? $this->stream->consume()
			: null;
	}


	#[\Deprecated('use tryConsumeTokenBeforeUnquotedString()', since: '3.0.5')]
	public function tryConsumeModifier(string ...$kind): ?Token
	{
		trigger_error(__METHOD__ . '() was renamed to tryConsumeTokenBeforeUnquotedString()', E_USER_DEPRECATED);
		return $this->tryConsumeTokenBeforeUnquotedString(...$kind);
	}


	public function isEnd(): bool
	{
		return $this->stream->peek()->isEnd();
	}


	/**
	 * Consumes the comma separating the tag name from its arguments.
	 * When $strict is false, a missing comma only triggers E_USER_DEPRECATED,
	 * which allows tags to phase in the required comma without breaking BC.
	 */
	public function consumeCommaBeforeArguments(bool $strict = true): void
	{
		if ($this->isEnd() || $this->stream->is(Token::Php_FilterPipe)) {
			return;
		} elseif ($strict) {
			$this->stream->consume(',');
		} elseif (!$this->stream->tryConsume(',')) {
			$position = Latte\Helpers::guessTemplatePosition($this->stream->peek()->position);
			trigger_error("Missing comma before tag arguments $position.", E_USER_DEPRECATED);
		}
	}


	/** @throws Latte\CompileException */
	private function parse(string $schema, bool $recovery = false): mixed
	{
		$symbol = self::SymbolNone; // We start off with no lookahead-token
		$this->startTokenStack = []; // Keep stack of start token
		$this->endTokenStack = []; // Keep stack of end token
		$token = null;
		$state = 0; // Start off in the initial state and keep a stack of previous states
		$stateStack = [$state];
		$this->semStack = []; // Semantic value stack (contains values of tokens and semantic action results)
		$stackPos = 0; // Current position in the stack(s)
		$this->shortArrays = new \SplObjectStorage;

		do {
			if (self::ActionBase[$state] === 0) {
				$rule = self::ActionDefault[$state];
			} else {
				if ($symbol === self::SymbolNone) {
					if (!$token) {
						$token = new Token(ord($schema), $schema);
					} elseif ($recovery && $this->isExpressionEnd($this->stream->peek(), $stateStack, $stackPos)) {
						$token = new Token(Token::End, '');
					} else {
						$token = $this->stream->consume();
					}
					$symbol = self::TokenToSymbol[$token->type];
				}

				$idx = self::ActionBase[$state] + $symbol;
				if ((($idx >= 0 && $idx < count(self::Action) && self::ActionCheck[$idx] === $symbol)
					|| ($state < self::Yy2Tblstate
						&& ($idx = self::ActionBase[$state + self::NumNonLeafStates] + $symbol) >= 0
						&& $idx < count(self::Action) && self::ActionCheck[$idx] === $symbol))
					&& ($action = self::Action[$idx]) !== self::DefaultAction
				) {
					/*
					>= numNonLeafStates: shift and reduce
					> 0: shift
					= 0: accept
					< 0: reduce
					= -YYUNEXPECTED: error
					*/
					if ($action > 0) { // shift
						$stackPos++;
						$stateStack[$stackPos] = $state = $action;
						$this->semStack[$stackPos] = $token->text;
						$this->startTokenStack[$stackPos] = $token;
						$this->endTokenStack[$stackPos] = $token;
						$symbol = self::SymbolNone;
						if ($action < self::NumNonLeafStates) {
							continue;
						}

						$rule = $action - self::NumNonLeafStates; // shift-and-reduce

					} else {
						$rule = -$action;
					}
				} else {
					$rule = self::ActionDefault[$state];
				}
			}

			do {
				if ($rule === 0) { // accept
					$this->finalizeShortArrays();
					return $this->semValue;

				} elseif ($rule !== self::UnexpectedTokenRule) { // reduce
					$lastEndToken = $this->endTokenStack[$stackPos] ?? $token;
					$this->reduce($rule, $stackPos);

					// Goto - shift nonterminal
					$ruleLength = self::RuleToLength[$rule];
					$stackPos -= $ruleLength;
					$nonTerminal = self::RuleToNonTerminal[$rule];
					$idx = self::GotoBase[$nonTerminal] + $stateStack[$stackPos];
					$state = $idx >= 0 && $idx < count(self::Goto) && self::GotoCheck[$idx] === $nonTerminal
						? self::Goto[$idx]
						: self::GotoDefault[$nonTerminal];

					$stackPos++;
					$stateStack[$stackPos] = $state;
					$this->semStack[$stackPos] = $this->semValue;
					$this->endTokenStack[$stackPos] = $lastEndToken;
					if ($ruleLength === 0) {
						$this->startTokenStack[$stackPos] = $token;
					}

				} else { // error
					throw new Latte\CompileException('Unexpected ' . ($token->text ? "'$token->text'" : 'end'), $token->position);
				}

				if ($state < self::NumNonLeafStates) {
					break;
				}

				$rule = $state - self::NumNonLeafStates; // shift-and-reduce
			} while (true);
		} while (true);
	}


	/**
	 * Is the token unexpected at a place where the expression can end? Only the states are gone through,
	 * because the reductions preceding the error cannot be taken back.
	 * @param  int[]  $stateStack
	 */
	private function isExpressionEnd(Token $token, array $stateStack, int $stackPos): bool
	{
		$symbol = self::TokenToSymbol[$token->type];
		$state = $stateStack[$stackPos];
		$newStates = []; // states pushed by the reductions

		while (true) {
			$action = $this->findAction($state, $symbol);
			$rule = $action === null ? self::ActionDefault[$state] : -$action;
			if ($rule === self::UnexpectedTokenRule) {
				return $this->findAction($state, 0) !== null; // 0 is the symbol number of EOF
			}

			while ($rule > 0) { // reduce
				$stackPos -= self::RuleToLength[$rule];
				$nonTerminal = self::RuleToNonTerminal[$rule];
				$idx = self::GotoBase[$nonTerminal] + ($newStates[$stackPos] ?? $stateStack[$stackPos]);
				$state = $idx >= 0 && $idx < count(self::Goto) && self::GotoCheck[$idx] === $nonTerminal
					? self::Goto[$idx]
					: self::GotoDefault[$nonTerminal];
				$newStates[++$stackPos] = $state;
				if ($state < self::NumNonLeafStates) {
					continue 2;
				}

				$rule = $state - self::NumNonLeafStates; // shift-and-reduce
			}

			return false; // shift or accept
		}
	}


	/**
	 * Returns the action for the symbol in the state, or null for the default one.
	 */
	private function findAction(int $state, int $symbol): ?int
	{
		$idx = self::ActionBase[$state] + $symbol;
		return self::ActionBase[$state] !== 0
			&& (($idx >= 0 && $idx < count(self::Action) && self::ActionCheck[$idx] === $symbol)
				|| ($state < self::Yy2Tblstate
					&& ($idx = self::ActionBase[$state + self::NumNonLeafStates] + $symbol) >= 0
					&& $idx < count(self::Action) && self::ActionCheck[$idx] === $symbol))
			&& self::Action[$idx] !== self::DefaultAction
			? self::Action[$idx]
			: null;
	}


	private function startPos(int $pos): ?Position
	{
		return $this->startTokenStack[$pos]->position;
	}


	private function endPos(int $pos): ?Position
	{
		// the end token may be a synthetic one without a position; fall back to the start token
		return $this->endTokenStack[$pos]->end ?? $this->startTokenStack[$pos]->end;
	}


	public function throwReservedKeywordException(Token $token): never
	{
		throw new Latte\CompileException("Keyword '$token->text' cannot be used in Latte.", $token->position);
	}


	private function checkFunctionName(Expression\FunctionCallNode $func): Expression\FunctionCallNode
	{
		if ($func->name instanceof NameNode && $func->name->isKeyword()) {
			$this->throwReservedKeywordException(new Token(0, (string) $func->name, $func->name->position));
		}
		return $func;
	}


	/**
	 * @param  array<Node\ArgumentNode|Node\VariadicPlaceholderNode|Node\ArgumentPlaceholderNode>  $args
	 * @return array<Node\ArgumentNode|Node\VariadicPlaceholderNode|Node\ArgumentPlaceholderNode>
	 */
	private function checkPlaceholders(array $args): array
	{
		$partial = $unpack = null;
		foreach ($args as $i => $arg) {
			if ($arg instanceof Node\ArgumentNode) {
				$unpack ??= $arg->unpack ? $arg : null;
			} elseif ($arg instanceof Node\VariadicPlaceholderNode && $i < count($args) - 1) {
				throw new CompileException('Variadic placeholder must be last', $arg->position);
			} elseif ($arg instanceof Node\ArgumentPlaceholderNode || count($args) > 1) {
				$partial ??= $arg;
			}
		}

		if ($partial && PHP_VERSION_ID < 80600) {
			throw new CompileException('Partial function application requires PHP 8.6', $partial->position);
		} elseif ($partial && $unpack) {
			throw new CompileException('Cannot combine partial application and unpacking', $unpack->position);
		}
		return $args;
	}


	private function warnUnqualifiedConstant(NameNode $name): NameNode
	{
		if ($name->kind === NameNode::KindNormal && !str_contains($name->name, '\\') && !str_starts_with($name->name, '__')) {
			$position = Latte\Helpers::guessTemplatePosition($name->position);
			trigger_error(
				"Using unqualified constant '$name->name' is deprecated. Use '\\$name->name' with a leading backslash $position",
				E_USER_DEPRECATED,
			);
		}
		return $name;
	}


	private static function handleBuiltinTypes(NameNode $name): NameNode|Node\IdentifierNode
	{
		$builtinTypes = [
			'bool' => true, 'int' => true, 'float' => true, 'string' => true, 'iterable' => true, 'void' => true,
			'object' => true, 'null' => true, 'false' => true, 'mixed' => true, 'never' => true, 'callable' => true,
			'self' => true, 'parent' => true, 'static' => true,
		];

		$lowerName = strtolower((string) $name);
		return isset($builtinTypes[$lowerName]) && $name->kind === NameNode::KindNormal
			? new Node\IdentifierNode($lowerName, $name->position)
			: $name;
	}


	private static function parseOffset(string $str, Position $position): Scalar\StringNode|Scalar\IntegerNode
	{
		if (!preg_match('/^(?:0|-?[1-9][0-9]*)$/', $str)) {
			return new Scalar\StringNode($str, $position);
		}

		$num = (int) $str;
		if ((string) $num !== $str) { // value overflows the integer range
			return new Scalar\StringNode($str, $position);
		}

		return new Scalar\IntegerNode($num, Scalar\IntegerNode::KindDecimal, $position);
	}


	/** @param ExpressionNode[]  $parts */
	private function parseDocString(
		string $startToken,
		array $parts,
		string $endToken,
		Position $startPos,
		Position $endPos,
		Position $errorPos,
	): Scalar\StringNode|Scalar\InterpolatedStringNode
	{
		$hereDoc = !str_contains($startToken, "'");
		preg_match('/\A[ \t]*/', $endToken, $matches);
		$indentation = $matches[0];
		if (str_contains($indentation, ' ') && str_contains($indentation, "\t")) {
			throw new CompileException('Invalid indentation - tabs and spaces cannot be mixed', $errorPos);

		} elseif (!$parts) {
			return new Scalar\StringNode('', $startPos, $endPos);

		} elseif (!$parts[0] instanceof Node\InterpolatedStringPartNode) {
			// If there is no leading encapsed string part, pretend there is an empty one
			$this->stripIndentation('', $indentation, true, false, $parts[0]->position);
		}

		$newParts = [];
		foreach ($parts as $i => $part) {
			if ($part instanceof Node\InterpolatedStringPartNode) {
				$isLast = $i === count($parts) - 1;
				$part->value = $this->stripIndentation(
					$part->value,
					$indentation,
					$i === 0,
					$isLast,
					$part->position,
				);
				if ($isLast) {
					$part->value = preg_replace('~(\r\n|\n|\r)\z~', '', $part->value);
				}
				if ($hereDoc) {
					$part->value = PhpHelpers::decodeEscapeSequences($part->value, null);
				}
				if ($i === 0 && $isLast) {
					return new Scalar\StringNode($part->value, $startPos, $endPos);
				}
				if ($part->value === '') {
					continue;
				}
			}
			$newParts[] = $part;
		}

		return new Scalar\InterpolatedStringNode($newParts, $startPos, $endPos);
	}


	private function stripIndentation(
		string $str,
		string $indentation,
		bool $atStart,
		bool $atEnd,
		Position $position,
	): string
	{
		if ($indentation === '') {
			return $str;
		}
		$start = $atStart ? '(?:(?<=\n)|\A)' : '(?<=\n)';
		$end = $atEnd ? '(?:(?=[\r\n])|\z)' : '(?=[\r\n])';
		$regex = '/' . $start . '([ \t]*)(' . $end . ')?/D';
		return preg_replace_callback(
			$regex,
			function ($matches) use ($indentation, $position) {
				$indentLen = strlen($indentation);
				$prefix = substr($matches[1], 0, $indentLen);
				if (str_contains($prefix, $indentation[0] === ' ' ? "\t" : ' ')) {
					throw new CompileException('Invalid indentation - tabs and spaces cannot be mixed', $position);
				} elseif (strlen($prefix) < $indentLen && !isset($matches[2])) {
					throw new CompileException(
						'Invalid body indentation level '
						. '(expecting an indentation level of at least ' . $indentLen . ')',
						$position,
					);
				}
				return substr($matches[0], strlen($prefix));
			},
			$str,
		);
	}


	public function convertArrayToList(Expression\ArrayNode $array): Node\ListNode
	{
		unset($this->shortArrays[$array]);
		$items = [];
		foreach ($array->items as $item) {
			$value = $item->value;
			if ($item->unpack) {
				throw new CompileException('Spread operator is not supported in assignments.', $value->position);
			}
			$value = match (true) {
				$value instanceof Expression\TemporaryNode => $value->value,
				$value instanceof Expression\ArrayNode && isset($this->shortArrays[$value]) => $this->convertArrayToList($value),
				default => $value,
			};
			$items[] = $value
				? new Node\ListItemNode($value, $item->key, $item->byRef, $item->position)
				: null;
		}
		return new Node\ListNode($items, $array->position);
	}


	private function finalizeShortArrays(): void
	{
		foreach ($this->shortArrays as $node) {
			$this->checkArrayItems($node);
		}
	}


	private function checkArrayItems(Expression\ArrayNode $array): void
	{
		foreach ($array->items as $item) {
			if ($item->value instanceof Expression\TemporaryNode) {
				throw new CompileException('Cannot use empty array elements or list() in arrays.', $item->position);
			}
		}
	}


	/**
	 * @param  Token[]  $tokens
	 * @return Token[]
	 */
	private function filterTokens(array $tokens): array
	{
		$this->text = '';
		$res = [];
		foreach ($tokens as $token) {
			$this->text .= $token->text;
			if (!$token->is(Token::Php_Whitespace, Token::Php_Comment)) {
				$res[] = $token;
			}
		}

		return $res;
	}
}
