<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes\Php\Expression;

use Latte\Compiler\Nodes\Php;
use Latte\Compiler\Nodes\Php\{ClosureUseNode, ExpressionNode};
use Latte\Compiler\{Position, PrintContext};


/**
 * Closure or arrow function (fn($x) => $x or function($x) use ($y) {}).
 */
class ClosureNode extends ExpressionNode implements Php\OperatorNode
{
	public function __construct(
		public bool $byRef,
		/** @var Php\ParameterNode[] */
		public array $params,
		/** @var ClosureUseNode[] */
		public array $uses,
		public Php\IdentifierNode|Php\NameNode|Php\ComplexTypeNode|null $returnType = null,
		public ?ExpressionNode $expr = null,
		public ?Position $position = null,
		public ?Position $end = null,
	) {
		(function (Php\ParameterNode ...$args) {})(...$params);
		(function (ClosureUseNode ...$args) {})(...$uses);
	}


	public function print(PrintContext $context): string
	{
		$arrowExpr = $this->getArrowExpr();
		return $arrowExpr
			? 'fn' . ($this->byRef ? '&' : '')
				. '(' . $context->implode($this->params) . ')'
				. ($this->returnType !== null ? ': ' . $this->returnType->print($context) : '')
				. ' => '
				. $arrowExpr->print($context)
			: 'function ' . ($this->byRef ? '&' : '')
				. '(' . $context->implode($this->params) . ')'
				. (!empty($this->uses) ? ' use (' . $context->implode($this->uses) . ')' : '')
				. ($this->returnType !== null ? ' : ' . $this->returnType->print($context) : '')
				. ($this->expr ? ' { return ' . $this->expr->print($context) . '; }' : ' {}');
	}


	public function getOperatorPrecedence(): array
	{
		// the body of an arrow function reaches as far as the code lets it, a block one is closed by braces
		return $this->getArrowExpr()
			? [10, self::AssocRight]
			: [PHP_INT_MAX, self::AssocLeft];
	}


	/** Returns the body when the closure prints as an arrow function, null when it prints as a block. */
	private function getArrowExpr(): ?ExpressionNode
	{
		foreach ($this->uses as $use) {
			if ($use->byRef) {
				return null;
			}
		}

		return $this->expr;
	}


	public function &getIterator(): \Generator
	{
		foreach (self::walk($this->params, fn(Php\ParameterNode ...$params) => null) as &$item) {
			yield $item;
		}

		foreach (self::walk($this->uses, fn(ClosureUseNode ...$uses) => null) as &$item) {
			yield $item;
		}

		if ($this->returnType) {
			yield $this->returnType;
		}
		if ($this->expr) {
			yield $this->expr;
		}
	}
}
