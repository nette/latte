<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes\Php\Expression;

use Latte\Compiler\Nodes\Php;
use Latte\Compiler\Nodes\Php\{ExpressionNode, IdentifierNode, NameNode};
use Latte\Compiler\{Position, PrintContext};


/**
 * Static method call with partial application or first-class callable support.
 */
class StaticMethodCallNode extends ExpressionNode
{
	public function __construct(
		public NameNode|ExpressionNode $class,
		public IdentifierNode|ExpressionNode $name,
		/** @var array<Php\ArgumentNode|Php\VariadicPlaceholderNode|Php\ArgumentPlaceholderNode> */
		public array $args = [],
		public ?Position $position = null,
		public ?Position $end = null,
	) {
		(function (Php\ArgumentNode|Php\VariadicPlaceholderNode|Php\ArgumentPlaceholderNode ...$args) {})(...$args);
	}


	public function isPartialApplication(): bool
	{
		return (bool) array_filter($this->args, fn($arg) => !$arg instanceof Php\ArgumentNode);
	}


	public function print(PrintContext $context): string
	{
		$name = match (true) {
			$this->name instanceof VariableNode => $this->name->print($context),
			$this->name instanceof ExpressionNode => '{' . $this->name->print($context) . '}',
			default => $context->checkName($this->name),
		};
		return $context->dereferenceExpr($this->class)
			. '::'
			. $name
			. '(' . $context->implode($this->args) . ')';
	}


	public function &getIterator(): \Generator
	{
		yield $this->class;
		yield $this->name;
		foreach (self::walk(
			$this->args,
			fn(Php\ArgumentNode|Php\VariadicPlaceholderNode|Php\ArgumentPlaceholderNode ...$args) => null,
		) as &$item) {
			yield $item;
		}
	}
}
