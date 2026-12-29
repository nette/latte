<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php\Expression;
use Latte\Compiler\PrintContext;


/**
 * Compound assignment to an array element routed through sandbox security policy.
 */
class AssignOpNode extends Expression\AssignOpNode
{
	public function __construct(Expression\AssignOpNode $from)
	{
		parent::__construct($from->var, $from->operator, $from->expr, $from->position);
	}


	public function print(PrintContext $context): string
	{
		if (!$this->var instanceof ArrayAccessNode) {
			return parent::print($context);

		} elseif ($this->operator === '??') {
			return $this->var->printCoalesceAssign($context, $context->format('%node', $this->expr));
		}

		$value = '$ʟ_value' . $context->generateId();
		return $this->var->printWritable($context, "$value = " . $context->format('%node', $this->expr)) . " $this->operator= $value";
	}
}
