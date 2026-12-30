<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes\Php\Expression;

use Latte\Compiler\Nodes\Php;
use Latte\Compiler\Nodes\Php\{ClosureUseNode, ExpressionNode};
use Latte\Compiler\{Position, PrintContext};
use Latte\Helpers;


class ClosureNode extends ExpressionNode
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
	) {
		(function (Php\ParameterNode ...$args) {})(...$params);
		(function (ClosureUseNode ...$args) {})(...$uses);
	}


	public function print(PrintContext $context): string
	{
		return $this->isArrow()
			? 'fn' . ($this->byRef ? '&' : '')
				. '(' . $context->implode($this->params) . ')'
				. ($this->returnType !== null ? ': ' . $this->returnType->print($context) : '')
				. ' => '
				. $this->expr->print($context)
			: 'function ' . ($this->byRef ? '&' : '')
				. '(' . $context->implode($this->params) . ')'
				. (!empty($this->uses) ? ' use (' . $context->implode($this->uses) . ')' : '')
				. ($this->returnType !== null ? ' : ' . $this->returnType->print($context) : '')
				. ($this->expr ? ' { return ' . $this->expr->print($context) . '; }' : ' {}');
	}


	/**
	 * Is it printed as an arrow function?
	 */
	public function isArrow(): bool
	{
		foreach ($this->uses as $use) {
			if ($use->byRef) {
				return false;
			}
		}

		return (bool) $this->expr;
	}


	public function &getIterator(): \Generator
	{
		foreach ($this->params as &$item) {
			yield $item;
		}
		Helpers::removeNulls($this->params);

		foreach ($this->uses as &$item) {
			yield $item;
		}
		Helpers::removeNulls($this->uses);

		if ($this->returnType) {
			yield $this->returnType;
		}
		if ($this->expr) {
			yield $this->expr;
		}
	}
}
