<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential\Nodes;

use Latte\CompileException;
use Latte\Compiler\Nodes\Php\ExpressionNode;
use Latte\Compiler\Nodes\StatementNode;
use Latte\Compiler\{PrintContext, Tag};


/**
 * {breakIf $cond}, {continueIf $cond}, {skipIf $cond}, {exitIf $cond}
 * Note: {skipIf} is like {continueIf} but doesn't increment $iterator->counter.
 */
class JumpNode extends StatementNode
{
	public string $type;
	public ExpressionNode $condition;

	/** number of {foreach} in whose {else} the tag is */
	private int $elseDepth = 0;


	public static function create(Tag $tag): static
	{
		$tag->expectArguments();
		$tag->outputMode = $tag->name === 'exitIf' // to not be in prepare()
			? $tag::OutputRemoveIndentation
			: $tag::OutputNone;

		$node = new static;
		for ($parent = $tag->parent; $parent; $parent = $parent->parent) {
			if ($parent->node instanceof ForeachNode && isset($parent->node->content)) { // {else} is not a part of the loop
				$node->elseDepth++;
			} elseif (!$parent->node instanceof IfNode && !$parent->node instanceof IfContentNode) {
				break;
			}
		}

		$pnode = $parent?->node;
		if (!match ($tag->name) {
			'breakIf', 'continueIf' => $pnode instanceof ForNode || $pnode instanceof ForeachNode || $pnode instanceof WhileNode,
			'skipIf' => $pnode instanceof ForeachNode,
			'exitIf' => !$node->elseDepth && (!$pnode || $pnode instanceof BlockNode || $pnode instanceof DefineNode),
		}) {
			throw new CompileException("Tag {{$tag->name}} is unexpected here.", $tag->position);
		}

		$last = $parent?->prefix === Tag::PrefixNone
			? $parent->htmlElement?->parent
			: $parent?->htmlElement;
		$el = $tag->htmlElement;
		while ($el && $el !== $last) {
			$el->breakable = true;
			$el = $el->parent;
		}

		$node->type = $tag->name;
		$node->condition = $tag->parser->parseExpression();
		return $node;
	}


	public function print(PrintContext $context): string
	{
		$jump = match ($this->type) {
			'breakIf' => 'break;',
			'continueIf' => 'continue;',
			'skipIf' => '{ $ʟ_it->skipRound(); continue; }',
			'exitIf' => 'return;',
		};
		if ($this->elseDepth) {
			$jump = '{ ' . str_repeat('$iterator = $ʟ_it = $ʟ_it->getParent(); ', $this->elseDepth) . $jump . ' }';
		}

		return $context->format("if (%node) %line %raw\n", $this->condition, $this->position, $jump);
	}


	public function &getIterator(): \Generator
	{
		yield $this->condition;
	}
}
