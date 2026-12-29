<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php;
use Latte\Compiler\Nodes\Php\Expression\VariableNode;
use Latte\Compiler\PrintContext;


/**
 * Array destructuring routed through sandbox security policy, as on an object it calls offsetGet().
 * As the target of {foreach} it is a variable, destructured right after the assignment.
 */
class ListNode extends Php\ListNode
{
	private const Variable = '$ʟ_list';


	public function __construct(Php\ListNode $from)
	{
		parent::__construct($from->items, $from->position);
	}


	public function print(PrintContext $context): string
	{
		return self::Variable;
	}


	public function printAfterAssign(PrintContext $context): string
	{
		return $this->printAssign($context) . ";\n";
	}


	/**
	 * Prints the destructuring of the value. When it holds a nested list, items are assigned one by one, so that
	 * the value of the nested one is checked too, in the order PHP does it.
	 */
	public function printAssign(PrintContext $context, string $value = self::Variable): string
	{
		$value = "\$this->global->sandbox->offset($value)";
		$nested = array_filter($this->items, fn(?Php\ListItemNode $item): bool => $item?->value instanceof Php\ListNode);
		if (!$nested) {
			return (new Php\ListNode($this->items))->print($context) . ' = ' . $value;
		}

		$source = '$ʟ_list' . $context->generateId();
		$res = ["$source = $value"];
		foreach ($this->items as $i => $item) {
			if (!$item) {
				continue;
			}

			$key = $item->key ?? new Php\Scalar\IntegerNode($i);
			if ($item->value instanceof Php\ListNode) {
				$name = 'ʟ_list' . $context->generateId();
				$res[] = (new Php\ListNode([new Php\ListItemNode(new VariableNode($name), $key)]))->print($context) . " = $source";
				$res[] = (new self($item->value))->printAssign($context, '$' . $name);
			} else {
				$res[] = (new Php\ListNode([new Php\ListItemNode($item->value, $key)]))->print($context) . " = $source";
			}
		}

		return '[' . implode(', ', $res) . '][0]';
	}
}
