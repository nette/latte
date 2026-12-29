<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php\{ArgumentNode, Expression};
use Latte\Compiler\PrintContext;
use Latte\Sandbox\SandboxExtension;


/**
 * Method call routed through sandbox security policy.
 */
class MethodCallNode extends Expression\MethodCallNode
{
	public function __construct(Expression\MethodCallNode $from)
	{
		parent::__construct($from->object, $from->name, $from->args, $from->nullsafe, $from->position);
	}


	public function print(PrintContext $context): string
	{
		if ($this->isPartialApplication()) {
			$args = $context->implode($this->args);
			return '$this->global->sandbox->closure(['
				. $this->object->print($context) . ', '
				. $context->memberAsString($this->name) . '])'
				. ($args === '...' ? '' : "($args)");
		}

		[$name, $member] = SandboxExtension::printCheckedMember($context, $this->name);
		/** @var ArgumentNode[] $args */
		$args = $this->args;
		$printedArgs = '';
		if ($args) {
			$var = '$ʟ_object' . $context->generateId();
			$object = "$var = " . $context->format('%node', $this->object);
			$printedArgs = "...\$this->global->sandbox->args([$var, " . ($member[0] === '{' ? substr($member, 1, -1) : $name) . '], '
				. $context->argumentsAsArray($args) . ')';
		} else {
			$object = $this->object->print($context);
		}

		return '$this->global->sandbox->method('
			. $object . ', '
			. $name . ')'
			. ($this->hasNullsafe() ? '?->' : '->') // short-circuiting of a nullsafe chain ends at the check
			. $member
			. "($printedArgs)";
	}
}
