<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php\Expression;
use Latte\Compiler\PrintContext;


class MethodCallNode extends Expression\MethodCallNode
{
	public function __construct(Expression\MethodCallNode $from)
	{
		parent::__construct($from->object, $from->name, $from->args, $from->nullsafe, $from->position);
	}


	public function print(PrintContext $context): string
	{
		$var = $this->hasNullsafe() // short-circuiting of a nullsafe chain ends at the check
			? '$ʟ_object' . $context->generateId()
			: null;
		$call = '$this->global->sandbox->callMethod('
			. ($var ?? $this->object->print($context)) . ', '
			. $context->memberAsString($this->name) . ', '
			. $context->argumentsAsArray($this->args) . ')';
		return $var
			? "(($var = " . $context->format('%node', $this->object) . ") === null ? null : $call)"
			: $call;
	}
}
