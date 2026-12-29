<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php\Expression;
use Latte\Compiler\PrintContext;
use Latte\Sandbox\SandboxExtension;


/**
 * Class constant access routed through sandbox security policy, when the class or name is known only at runtime.
 */
class ClassConstantFetchNode extends Expression\ClassConstantFetchNode
{
	public function __construct(Expression\ClassConstantFetchNode $from)
	{
		parent::__construct($from->class, $from->name, $from->position);
	}


	public function print(PrintContext $context): string
	{
		[$name, $member] = SandboxExtension::printCheckedMember($context, $this->name, toString: true);
		return '$this->global->sandbox->constant('
			. $context->memberAsString($this->class) . ', '
			. $name . ')'
			. '::'
			. $member;
	}
}
