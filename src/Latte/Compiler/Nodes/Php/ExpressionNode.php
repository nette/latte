<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes\Php;

use Latte\Compiler\Node;


abstract class ExpressionNode extends Node
{
	public function isWritable(): bool
	{
		return $this instanceof Expression\ArrayAccessNode
			|| ($this instanceof Expression\PropertyFetchNode && !$this->nullsafe)
			|| $this instanceof Expression\StaticPropertyFetchNode
			|| $this instanceof Expression\VariableNode;
	}


	public function isVariable(): bool
	{
		return $this instanceof Expression\ArrayAccessNode
			|| $this instanceof Expression\PropertyFetchNode
			|| $this instanceof Expression\StaticPropertyFetchNode
			|| $this instanceof Expression\VariableNode;
	}


	public function isCall(): bool
	{
		return $this instanceof Expression\FunctionCallNode
			|| $this instanceof Expression\MethodCallNode
			|| $this instanceof Expression\StaticMethodCallNode;
	}


	/**
	 * Checks whether a ?-> stands anywhere along the chain the expression reads through.
	 */
	protected function hasNullsafe(): bool
	{
		for ($node = $this; $node; $node = $node->reachInto()) {
			if (($node instanceof Expression\PropertyFetchNode || $node instanceof Expression\MethodCallNode) && $node->nullsafe) {
				return true;
			}
		}

		return false;
	}


	/**
	 * Returns the expression this one reads out of; null where it reads out of nothing.
	 */
	private function reachInto(): ?self
	{
		return match (true) {
			$this instanceof Expression\PropertyFetchNode, $this instanceof Expression\MethodCallNode => $this->object,
			$this instanceof Expression\ArrayAccessNode => $this->expr,
			$this instanceof Expression\StaticPropertyFetchNode,
			$this instanceof Expression\StaticMethodCallNode => $this->class instanceof self
				? $this->class
				: null,
			default => null,
		};
	}
}
