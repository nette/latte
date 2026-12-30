<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential\Nodes;

use Latte\CompileException;
use Latte\Compiler\Nodes\{AreaNode, StatementNode};
use Latte\Compiler\Nodes\Php\{ExpressionNode, ListNode};
use Latte\Compiler\{PrintContext, Tag};


/**
 * {iterateWhile [$cond]} ... {/iterateWhile [$cond]}
 * Groups consecutive items in {foreach} by condition.
 */
class IterateWhileNode extends StatementNode
{
	public ExpressionNode $condition;
	public AreaNode $content;
	public bool $postTest;
	private ForeachNode $foreach;


	/** @return \Generator<int, ?list<string>, array{AreaNode, ?Tag}, static> */
	public static function create(Tag $tag): \Generator
	{
		$foreach = $tag->closestTag([ForeachNode::class])?->node;
		if (!$foreach instanceof ForeachNode) {
			throw new CompileException("Tag {{$tag->name}} must be inside {foreach} ... {/foreach}.", $tag->position);
		}

		$node = $tag->node = new static;
		$node->postTest = $tag->parser->isEnd();
		if (!$node->postTest) {
			$node->condition = $tag->parser->parseExpression();
		}

		$node->foreach = $foreach;
		[$node->content, $nextTag] = yield;
		if ($node->postTest) {
			assert($nextTag !== null);
			$nextTag->expectArguments();
			$node->condition = $nextTag->parser->parseExpression();
		}

		return $node;
	}


	public function print(PrintContext $context): string
	{
		$stmt = $context->format(
			<<<'XX'
				if (!$ʟ_it->hasNext() || !(%node)) %line {
					break;
				}
				$ʟ_it->next();
				[%node, %node] = [$ʟ_it->key(), $ʟ_it->current()];
				XX,
			$this->condition,
			$this->postTest ? $this->tagRanges[1] ?? null : $this->position,
			$this->foreach->key,
			$this->foreach->value,
		);
		if ($this->foreach->value instanceof ListNode && ($after = $this->foreach->value->printAfterAssign($context))) {
			$stmt .= "\n" . $after;
		}

		$stmt = $this->postTest
			? $this->content->print($context) . "\n" . $stmt
			: $stmt . "\n" . $this->content->print($context);

		return $context->format(
			<<<'XX'
				do %line {
					%raw
				} while (true);

				XX,
			$this->position,
			$stmt,
		);
	}


	public function &getIterator(): \Generator
	{
		yield $this->condition;
		yield $this->content;
	}
}
