<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes\Php\Expression;

use Latte\Compiler\Nodes\Php\{ExpressionNode, NameNode};
use Latte\Compiler\{Position, PrintContext};


class InstanceofNode extends ExpressionNode
{
	public function __construct(
		public ExpressionNode $expr,
		public NameNode|ExpressionNode $class,
		public ?Position $position = null,
	) {
	}


	public function print(PrintContext $context): string
	{
		return $context->postfixOp($this, $this->expr, ' instanceof ')
			. $context->parenthesizeClass($this->class);
	}


	public function &getIterator(): \Generator
	{
		yield $this->expr;
		yield $this->class;
	}
}
