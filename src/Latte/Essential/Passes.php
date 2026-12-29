<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential;

use Latte\{CompileException, ContentType, Engine};
use Latte\Compiler\{Node, NodeHelpers, NodeTraverser, PrintContext};
use Latte\Compiler\Nodes\{FragmentNode, Php, PrintNode, TemplateNode, TextNode};
use Latte\Compiler\Nodes\Html\{AttributeNode, ElementNode};
use Latte\Compiler\Nodes\Php\Expression;
use Latte\Compiler\Nodes\Php\Expression\VariableNode;
use Latte\Essential\Nodes\NAttrNode;
use Latte\Runtime\HtmlHelpers;
use function is_string;
use const ENT_HTML5, ENT_QUOTES;


final class Passes
{
	public function __construct(
		private Engine $engine,
	) {
	}


	/**
	 * Enable custom functions.
	 */
	public function customFunctionsPass(TemplateNode $node): void
	{
		$functions = $this->engine->getFunctions();
		$names = array_keys($functions);
		$names = array_combine(array_map('strtolower', $names), $names);

		(new NodeTraverser)->traverse($node, function (Node $node) use ($names) {
			if (($node instanceof Expression\FunctionCallNode || $node instanceof Expression\FunctionCallableNode)
				&& $node->name instanceof Php\NameNode
				&& ($orig = $names[strtolower((string) $node->name)] ?? null)
			) {
				if ((string) $node->name !== $orig) {
					trigger_error("Case mismatch on function name '{$node->name}', correct name is '$orig'.", E_USER_WARNING);
				}

				if ($node instanceof Expression\FunctionCallableNode) {
					return new Expression\AuxiliaryNode(
						fn() => '(fn(...$ʟ_args) => ($this->global->fn->' . $orig . ')($this, ...$ʟ_args))',
					);
				}

				return new Expression\AuxiliaryNode(
					fn(PrintContext $context, ...$args) => '($this->global->fn->' . $orig . ')($this, ' . $context->implode($args) . ')',
					$node->args,
				);
			}
		});
	}


	/**
	 * $ʟ_xxx, $GLOBALS and $this are forbidden
	 */
	public function forbiddenVariablesPass(TemplateNode $node): void
	{
		$forbidden = $this->engine->isStrictParsing() ? ['GLOBALS', 'this'] : ['GLOBALS'];
		(new NodeTraverser)->traverse($node, function (Node $node) use ($forbidden) {
			if ($node instanceof VariableNode
				&& is_string($node->name)
				&& (str_starts_with($node->name, 'ʟ_') || in_array($node->name, $forbidden, true))
			) {
				throw new CompileException("Forbidden variable \$$node->name.", $node->position);
			}
		});
	}


	/**
	 * Validate PrintNode inside <script> - prevent quotes after PrintNode
	 */
	public function scriptTagQuotesPass(TemplateNode $node): void
	{
		if ($node->contentType !== ContentType::Html) {
			return;
		}
		(new NodeTraverser)->traverse($node, function (Node $node) {
			if ($node instanceof ElementNode && $node->is('script')
				&& (!is_string($type = $node->getAttribute('type')) || HtmlHelpers::classifyScriptType($type) === ContentType::JavaScript)
			) {
				$prev = null;
				foreach ($node->content ?? [] as $child) {
					if ($prev instanceof PrintNode && $child instanceof TextNode) {
						if (preg_match('/^["\']/', $child->content)) {
							throw new CompileException('Do not place print statement {...} inside quotes in JavaScript.', $prev->position);
						}
					}
					$prev = $child;
				}
			}
		});
	}


	/**
	 * Forbids a second attribute type in <script>: browsers use the first one, which may differ from the one
	 * the content is escaped by.
	 */
	public function scriptTypePass(TemplateNode $node): void
	{
		if ($node->contentType !== ContentType::Html) {
			return;
		}

		$isType = fn(Node $node): bool => $node instanceof AttributeNode
			&& strtolower(NodeHelpers::toText($node->name) ?? '') === 'type';

		foreach (NodeHelpers::find($node, fn(Node $node) => $node instanceof ElementNode) as $elem) {
			if (!$elem->is('script') || $elem->getAttribute('type') === null) {
				continue;
			}

			$types = NodeHelpers::find($elem->attributes, $isType);
			if (isset($types[1])) {
				throw new CompileException('Attribute type is used multiple times in <script>.', $types[1]->position);
			}

			foreach (NodeHelpers::find($elem->attributes, fn(Node $node) => $node instanceof NAttrNode) as $attr) {
				$attr->usedNames[] = 'type';
			}
		}
	}


	/**
	 * Validates and secures potentially dangerous URLs attributes in HTML elements.
	 */
	public function checkUrlsPass(TemplateNode $node): void
	{
		if ($node->contentType !== ContentType::Html) {
			return;
		}

		$elem = null;
		(new NodeTraverser)->traverse($node, function (Node $node) use (&$elem) {
			if ($node instanceof ElementNode) {
				$elem = $node;

			} elseif ($node instanceof AttributeNode
				&& $elem && $node->value && $node->name instanceof TextNode
				&& HtmlHelpers::isUrlAttribute($elem->name, $node->name->content)
			) {
				self::checkUrlScheme($node->value);
			}
		});
	}


	/**
	 * Adds the check to all prints that can form the scheme of a URL composed of several parts.
	 * Returns true if the scheme cannot continue behind the node.
	 */
	private static function checkUrlScheme(Node $node, bool $ended = false): bool
	{
		if ($node instanceof TextNode) {
			$text = html_entity_decode($node->content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			return $ended || preg_match('~[^a-z0-9+.\x00-\x20-]~i', $text); // browsers skip control characters

		} elseif ($node instanceof PrintNode) {
			self::addUrlCheck($node->modifier, $ended);
			return $ended;
		}

		foreach ($node as $child) {
			$res = self::checkUrlScheme($child, $ended);
			if ($node instanceof FragmentNode) { // content of a {tag} may not be printed
				$ended = $res;
			}
		}

		return $ended;
	}


	private static function addUrlCheck(Php\ModifierNode $modifier, bool $ended = false): void
	{
		if (
			!$modifier->removeFilter('nocheck') && !$modifier->removeFilter('noCheck') && !$ended
			&& !$modifier->hasFilter('datastream') && !$modifier->hasFilter('dataStream')
		) {
			$modifier->filters[] = new Php\FilterNode(new Php\IdentifierNode('checkUrl'));
		}
	}
}
