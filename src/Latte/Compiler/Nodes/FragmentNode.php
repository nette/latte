<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes;

use Latte\Compiler\PrintContext;
use Latte\Helpers;
use function count;


final class FragmentNode extends AreaNode
{
	/** @var AreaNode[] */
	public array $children = [];


	/** @param AreaNode[] $children */
	public function __construct(array $children = [])
	{
		foreach ($children as $child) {
			$this->append($child);
		}
	}


	public function append(AreaNode $node): static
	{
		if ($node instanceof self) {
			$this->children = array_merge($this->children, $node->children);
		} elseif (!$node instanceof NopNode) {
			$this->children[] = $node;
		}
		$this->position ??= $node->position;
		return $this;
	}


	public function simplify(bool $allowsNull = true): ?AreaNode
	{
		return match (true) {
			!$this->children => $allowsNull ? null : $this,
			count($this->children) === 1 => $this->children[0],
			default => $this,
		};
	}


	public function print(PrintContext $context): string
	{
		$url = $context->getEscaper()->isInUrlScheme() ? $context->beginEscape() : null;
		$res = '';
		foreach ($this->children as $child) {
			$res .= $child->print($context);
			if ($url && $child instanceof TextNode) { // text inside {if} may not be printed, so it does not count behind {/if}
				$url->leaveUrlScheme($child->content);
			}
		}

		if ($url) {
			$context->restoreEscape();
		}
		return $res;
	}


	public function &getIterator(): \Generator
	{
		foreach ($this->children as &$item) {
			yield $item;
		}
		Helpers::removeNulls($this->children);
	}
}
