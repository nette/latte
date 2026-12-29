<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php\Expression;
use Latte\Compiler\PrintContext;


class PropertyFetchNode extends Expression\PropertyFetchNode
{
	use MemberAccess;

	public function __construct(Expression\PropertyFetchNode $from)
	{
		parent::__construct($from->object, $from->name, $from->nullsafe, $from->position);
	}


	public function print(PrintContext $context): string
	{
		return implode('', $this->printParts($context));
	}


	/**
	 * Prints the checked object and the access to its property.
	 * @return array{string, string}
	 */
	public function printParts(PrintContext $context): array
	{
		[$name, $member] = $this->printName($context, $this->name);
		return [
			'$this->global->sandbox->prop(' . $this->object->print($context) . ', ' . $name . ')',
			($this->hasNullsafe() ? '?->' : '->') . $member, // short-circuiting of a nullsafe chain ends at the check
		];
	}
}
