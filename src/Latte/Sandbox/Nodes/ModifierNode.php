<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php;
use Latte\Compiler\PrintContext;


/**
 * Filters whose result is checked by the policy before it is encoded to JSON.
 */
class ModifierNode extends Php\ModifierNode
{
	public function __construct(Php\ModifierNode $from)
	{
		parent::__construct($from->filters, $from->escape, $from->position);
	}


	public function printSimple(PrintContext $context, string $expr): string
	{
		$escaper = $context->getEscaper();
		if (!$this->escape || $this->hasFilter('noescape') || !$escaper->encodesJson()) {
			return parent::printSimple($context, $expr);
		}

		foreach ($this->filters as $filter) {
			$expr = $filter->printSimple($context, $expr);
		}

		return $escaper->escape('$this->global->sandbox->jsLiteral(' . $expr . ')');
	}
}
