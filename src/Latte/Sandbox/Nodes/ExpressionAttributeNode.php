<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Html;
use Latte\Compiler\Nodes\Php\ModifierNode;
use Latte\Compiler\PrintContext;


/**
 * Dynamic HTML attribute whose value encoded to JSON is checked by the sandbox security policy.
 */
class ExpressionAttributeNode extends Html\ExpressionAttributeNode
{
	public function __construct(Html\ExpressionAttributeNode $from)
	{
		parent::__construct($from->name, $from->value, $from->modifier, $from->indentation, $from->position, $from->end);
	}


	protected function printValue(PrintContext $context, ModifierNode $modifier, ?string $type): string
	{
		$value = parent::printValue($context, $modifier, $type);
		return match ($type) {
			'json' => '$this->global->sandbox->json(' . $value . ')',
			'data' => '$this->global->sandbox->dataAttribute(' . $value . ')',
			default => $value,
		};
	}
}
