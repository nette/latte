<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler;

use Latte;
use Latte\Compiler\Nodes\Php\ExpressionNode;
use function is_string, sprintf;


/**
 * Utility functions for working with AST nodes.
 */
final class NodeHelpers
{
	/**
	 * Finds all nodes matching the filter and returns them in traversal order.
	 * The filter is either a node class or a predicate. Passing a class narrows the
	 * return type to that class, so the caller does not have to annotate it.
	 * @template T of Node
	 * @param class-string<T>|callable(Node): bool  $filter
	 * @return ($filter is class-string ? list<T> : list<Node>)
	 */
	public static function find(Node $node, string|callable $filter): array
	{
		$predicate = self::toPredicate($filter);
		$found = [];
		(new NodeTraverser)
			->traverse($node, enter: function (Node $node) use ($predicate, &$found) {
				if ($predicate($node)) {
					$found[] = $node;
				}
			});
		return $found;
	}


	/**
	 * Finds the first node matching the filter, or null if none.
	 * @template T of Node
	 * @param class-string<T>|callable(Node): bool  $filter
	 * @return ($filter is class-string ? T|null : Node|null)
	 */
	public static function findFirst(Node $node, string|callable $filter): ?Node
	{
		$predicate = self::toPredicate($filter);
		$found = null;
		(new NodeTraverser)
			->traverse($node, enter: function (Node $node) use ($predicate, &$found) {
				if ($predicate($node)) {
					$found = $node;
					return NodeTraverser::StopTraversal;
				}
			});
		return $found;
	}


	/**
	 * @param class-string<Node>|callable(Node): bool  $filter
	 * @return callable(Node): bool
	 */
	private static function toPredicate(string|callable $filter): callable
	{
		if (!is_string($filter)) {
			return $filter;
		}

		if (!is_a($filter, Node::class, allow_string: true)) {
			throw new \LogicException(sprintf('Filter must be a %s subclass, %s given.', Node::class, $filter));
		}

		return static fn(Node $node): bool => $node instanceof $filter;
	}


	/**
	 * Creates a deep clone of the node tree.
	 */
	public static function clone(Node $node): Node
	{
		return (new NodeTraverser)
			->traverse($node, enter: fn(Node $node) => clone $node) ?? throw new \LogicException;
	}


	/** @deprecated use ExpressionNode::toValue() */
	public static function toValue(ExpressionNode $node, bool $constants = false): mixed
	{
		return $node->toValue($constants);
	}


	/**
	 * Extracts plain text from a node if it contains only static text, or returns null.
	 */
	public static function toText(?Node $node): ?string
	{
		if ($node instanceof Nodes\FragmentNode) {
			$res = '';
			foreach ($node->children as $child) {
				if (($s = self::toText($child)) === null) {
					return null;
				}
				$res .= $s;
			}

			return $res;
		}

		return match (true) {
			$node instanceof Nodes\TextNode => $node->content,
			$node instanceof Nodes\NopNode => '',
			default => null,
		};
	}


	/**
	 * Checks that no positional argument follows a named one, as the arguments are bound to parameters
	 * by position and by name. Unpacking may stand anywhere.
	 */
	public static function checkArgumentOrder(Nodes\Php\Expression\ArrayNode $args): void
	{
		$named = false;
		foreach ($args->items as $item) {
			if ($item->key) {
				$named = true;
			} elseif ($named && !$item->unpack) {
				$position = Latte\Helpers::guessTemplatePosition($item->position);
				trigger_error("Positional argument after a named argument is deprecated ($position)", E_USER_DEPRECATED);
				return;
			}
		}
	}
}
