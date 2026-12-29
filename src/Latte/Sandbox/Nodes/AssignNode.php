<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php\Expression;
use Latte\Compiler\PrintContext;


/**
 * Assignment to an array element and destructuring routed through sandbox security policy.
 */
class AssignNode extends Expression\AssignNode
{
	public function __construct(Expression\AssignNode $from)
	{
		parent::__construct($from->var, $from->expr, $from->byRef, $from->position);
	}


	public function print(PrintContext $context): string
	{
		if ($this->var instanceof ListNode) {
			return $this->var->printAssign($context, $this->expr->print($context));

		} elseif ($this->var instanceof ArrayAccessNode && $this->byRef) {
			$source = '$ʟ_source' . $context->generateId();
			return '[' . $this->var->printWritable($context, "$source = &" . $this->expr->print($context)) . " = &$source, "
				. "$source = &\$ʟ_none][0]"; // $source must not stay a part of the reference

		} elseif ($this->var instanceof ArrayAccessNode) {
			$value = '$ʟ_value' . $context->generateId();
			return $this->var->printWritable($context, "$value = " . $context->format('%node', $this->expr)) . " = $value";
		}

		return parent::print($context);
	}
}
