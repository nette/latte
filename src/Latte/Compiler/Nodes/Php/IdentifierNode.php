<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes\Php;

use Latte\Compiler\{Node, Position, PrintContext};


/**
 * Simple identifier (unqualified name).
 */
class IdentifierNode extends Node
{
	public function __construct(
		public string $name,
		public ?Position $position = null,
		public ?Position $end = null,
	) {
	}


	public function __toString(): string
	{
		return $this->name;
	}


	public function print(PrintContext $context): string
	{
		return $context->checkName($this);
	}


	public function &getIterator(): \Generator
	{
		false && yield;
	}
}
