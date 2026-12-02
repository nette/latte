<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php;
use Latte\Compiler\PrintContext;


/**
 * Chain of filters whose escaped result is checked by the sandbox security policy when encoded to JSON.
 */
class ModifierNode extends Php\ModifierNode
{
	public function __construct(Php\ModifierNode $from)
	{
		parent::__construct($from->filters, $from->escape, $from->position, $from->end);
	}


	public function printSimple(PrintContext $context, string $expr): string
	{
		$escaper = $context->getEscaper();
		return $this->escape && $escaper->encodesJson()
			? $escaper->escape('$this->global->sandbox->jsLiteral(' . Php\FilterNode::printSimple($context, $this->filters, $expr) . ')')
			: parent::printSimple($context, $expr);
	}
}
