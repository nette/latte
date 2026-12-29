<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php;
use Latte\Compiler\PrintContext;


/**
 * Filter that iterates or counts the filtered value, routed through sandbox security policy.
 */
class FilterNode extends Php\FilterNode
{
	public function __construct(Php\FilterNode $from)
	{
		parent::__construct($from->name, $from->args, $from->nullsafe, $from->position, $from->end);
	}


	protected function printCall(PrintContext $context, string $value): string
	{
		return parent::printCall(
			$context,
			'$this->global->sandbox->filterValue($this->filters, ' . $context->encodeString($this->name->name) . ", $value)",
		);
	}
}
