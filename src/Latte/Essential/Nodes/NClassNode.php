<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential\Nodes;

use Latte\{CompileException, Runtime as LR};
use Latte\Compiler\Nodes\Php\Expression\ArrayNode;
use Latte\Compiler\Nodes\StatementNode;
use Latte\Compiler\{PrintContext, Tag};
use function is_array;


/**
 * <div n:class="$isActive ? active, highlight">
 */
final class NClassNode extends StatementNode
{
	public ArrayNode $args;


	public static function create(Tag $tag): static
	{
		assert($tag->htmlElement !== null);
		if ($tag->htmlElement->getAttribute('class')) {
			throw new CompileException('It is not possible to combine class with n:class.', $tag->position);
		}

		$tag->expectArguments();
		$node = new static;
		$node->args = $tag->parser->parseArguments();
		return $node;
	}


	public function print(PrintContext $context): string
	{
		return $context->format(
			'echo %raw::classAttribute(%node) %line;',
			self::class,
			$this->args,
			$this->position,
		);
	}


	/** @param  array<mixed>  $args */
	public static function classAttribute(array $args): string
	{
		$classes = [];
		foreach ($args as $arg) {
			if (is_array($arg)) {
				foreach ($arg as $name => $value) {
					$classes[] = $value === true ? $name : $value;
				}
			} else {
				$classes[] = $arg;
			}
		}

		$classes = array_filter($classes);
		return $classes ? ' class="' . LR\HtmlHelpers::escapeAttr(implode(' ', array_unique($classes))) . '"' : '';
	}


	public function &getIterator(): \Generator
	{
		yield $this->args;
	}
}
