<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\{NodeHelpers, PrintContext, Tag};
use Latte\Compiler\Nodes\Php\Expression\ArrayNode;
use Latte\Compiler\Nodes\Php\ExpressionNode;
use Latte\Compiler\Nodes\StatementNode;


/**
 * {sandbox 'file.latte'}
 * Isolated template rendering with sandbox policy.
 */
class SandboxNode extends StatementNode
{
	public ExpressionNode $file;
	public ArrayNode $args;


	public static function create(Tag $tag): static
	{
		$tag->outputMode = $tag::OutputRemoveIndentation;
		$tag->expectArguments();
		$node = new static;
		$node->file = $tag->parser->parseUnquotedStringOrExpression();
		$tag->parser->stream->tryConsume(',');
		$node->args = $tag->parser->parseArguments();
		NodeHelpers::checkArgumentOrder($node->args);
		return $node;
	}


	public function print(PrintContext $context): string
	{
		return $context->format(
			<<<'XX'
				ob_start(fn() => '');
				try {
					$this->createTemplate(%raw, %raw, 'sandbox')->renderToContentType(%dump) %line;
				} catch (\Throwable $ʟ_e) {
					if (isset($this->global->coreExceptionHandler)) {
						ob_clean();
						($this->global->coreExceptionHandler)($ʟ_e, $this);
					} else {
						throw $ʟ_e;
					}
				} finally {
					echo ob_get_clean();
				}


				XX,
			$context->ensureString($this->file, 'Template name'),
			$context->ensureArguments($this->args),
			$context->getEscaper()->export(),
			$this->position,
		);
	}


	public function &getIterator(): \Generator
	{
		yield $this->file;
		yield $this->args;
	}
}
