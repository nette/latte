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
 * Static property access routed through sandbox security policy.
 */
class StaticPropertyFetchNode extends Expression\StaticPropertyFetchNode
{
	public function __construct(Expression\StaticPropertyFetchNode $from)
	{
		parent::__construct($from->class, $from->name, $from->position);
	}


	public function print(PrintContext $context): string
	{
		return implode('', $this->printParts($context));
	}


	/**
	 * Prints the checked class and the access to its property.
	 * @return array{string, string}
	 */
	public function printParts(PrintContext $context): array
	{
		[$name, $member] = SandboxExtension::printCheckedMember($context, $this->name, toString: true);
		return ['$this->global->sandbox->prop(' . $context->memberAsString($this->class) . ', ' . $name . ')', '::$' . $member];
	}
}
