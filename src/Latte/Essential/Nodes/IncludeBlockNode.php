<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential\Nodes;

use Latte\CompileException;
use Latte\Compiler\{Block, NodeHelpers, PhpHelpers, PrintContext, Tag, TemplateParser};
use Latte\Compiler\Nodes\Php\Expression\ArrayNode;
use Latte\Compiler\Nodes\Php\{ExpressionNode, ModifierNode, Scalar};
use Latte\Compiler\Nodes\StatementNode;
use Latte\Runtime\Template;


/**
 * {include #name|parent|this [from 'file.latte']}
 */
class IncludeBlockNode extends StatementNode
{
	/** null in {include parent}/{include this} inside a dynamically named block; the name is taken from the runtime */
	public ?ExpressionNode $name = null;
	public ?ExpressionNode $from = null;
	public ArrayNode $args;
	public ModifierNode $modifier;
	public int|string|null $layer;
	public bool $parent = false;

	/** @var Block[][] */
	public array $blocks;


	public static function create(Tag $tag, TemplateParser $parser): static
	{
		$tag->outputMode = $tag::OutputRemoveIndentation;

		$tag->expectArguments();
		$node = new static;
		$stream = $tag->parser->stream;
		$tag->parser->tryConsumeTokenBeforeUnquotedString('block') ?? $stream->tryConsume('#');
		$node->name = $tag->parser->parseUnquotedStringOrExpression();
		$tokenName = $stream->peek(-1);

		if ($stream->tryConsume('from')) {
			$node->from = $tag->parser->parseUnquotedStringOrExpression();
		}

		$stream->tryConsume(',');
		$node->args = $tag->parser->parseArguments();
		NodeHelpers::checkArgumentOrder($node->args);
		$node->modifier = $tag->parser->parseModifier();

		$node->parent = $tokenName->is('parent');
		if ($node->parent && $node->modifier->filters) {
			throw new CompileException('Filters are not allowed in {include parent}', $tag->position);

		} elseif ($node->parent || $tokenName->is('this')) {
			$item = $tag->closestTag(
				[BlockNode::class, DefineNode::class],
				fn($item) => ($item->node instanceof BlockNode || $item->node instanceof DefineNode)
					&& $item->node->block && (!$item->node->block->isDynamic() || !$node->from),
			);
			if (!$item || !($item->node instanceof BlockNode || $item->node instanceof DefineNode)) {
				throw new CompileException("Cannot include $tokenName->text block outside of any block.", $tag->position);
			}

			assert($item->node->block !== null);
			$node->name = $item->node->block->isDynamic()
				? null // the name of the enclosing block is known only at runtime
				: $item->node->block->name;
		}

		$node->modifier->escape = !$node->modifier->removeFilter('noescape') && !$node->parent;
		$node->blocks = &$parser->blocks;
		$node->layer = $parser->blockLayer;
		return $node;
	}


	public function print(PrintContext $context): string
	{
		$escaper = $context->getEscaper();
		$content = $this->modifier->filters ? $context->format('%modifyContent($s)', $this->modifier) : '$s';
		$content = $this->modifier->escape ? $content : $escaper->escapeMandatory($content, $this->position);
		$contentFilter = match (true) {
			$content !== '$s' => $context->format(
				'function ($s, $type) { $ʟ_fi = new LR\FilterInfo($type); return %raw %line; }',
				$content,
				$this->position,
			),
			$this->modifier->escape => PhpHelpers::dump($escaper->export()),
			default => '',
		};

		return $this->from
			? $this->printBlockFrom($context, $contentFilter)
			: $this->printBlock($context, $contentFilter);
	}


	private function printBlock(PrintContext $context, string $contentFilter): string
	{
		if ($this->name instanceof Scalar\StringNode || $this->name instanceof Scalar\IntegerNode) {
			$staticName = (string) $this->name->value;
			$block = ($this->layer !== null
				? $this->blocks[$this->layer][$staticName] ?? null
				: null) ?? $this->blocks[Template::LayerLocal][$staticName] ?? null;
		}

		return $context->format(
			'$this->render' . ($this->parent ? 'ParentBlock' : 'Block')
			. '(%raw, %raw? + '
			. ($this->name === null || (isset($block) && !$block->parameters) ? 'get_defined_vars()' : '[]')
			. '%raw) %line;',
			$this->name === null ? 'null' : $context->ensureString($this->name, 'Block name'),
			$context->ensureArguments($this->args),
			$contentFilter ? ", $contentFilter" : '',
			$this->position,
		);
	}


	private function printBlockFrom(PrintContext $context, string $contentFilter): string
	{
		assert($this->from !== null && $this->name !== null);
		return $context->format(
			'$this->createTemplate(%raw, %raw? + $this->getNamedParameters(), "include")->renderToContentType(%raw, %raw) %line;',
			$context->ensureString($this->from, 'Template name'),
			$context->ensureArguments($this->args),
			$contentFilter,
			$context->ensureString($this->name, 'Block name'),
			$this->position,
		);
	}


	public function &getIterator(): \Generator
	{
		if ($this->name) {
			yield $this->name;
		}
		if ($this->from) {
			yield $this->from;
		}
		yield $this->args;
		yield $this->modifier;
	}
}
