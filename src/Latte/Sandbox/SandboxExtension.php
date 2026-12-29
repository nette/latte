<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox;

use Latte;
use Latte\Compiler\{Node, NodeTraverser, Position, PrintContext};
use Latte\Compiler\Nodes\{Html, Php, TemplateNode};
use Latte\Compiler\Nodes\Php\Expression;
use Latte\{Engine, SecurityViolationException};
use Latte\Runtime\Template;
use function in_array, is_string;


/**
 * Security protection for the sandbox.
 */
final class SandboxExtension extends Latte\Extension
{
	private const ForbiddenVariables = ['this', '_GET', '_POST', '_COOKIE', '_FILES', '_SERVER', '_ENV', '_REQUEST', '_SESSION'];

	private ?Latte\Policy $policy;

	/** @var array<string, string>  lowercase name => name */
	private array $customFunctions = [];

	/** @var array<string, callable> */
	private array $filters = [];
	private bool $constantsWarned = false;


	public function beforeCompile(Engine $engine): void
	{
		$this->policy = $engine->getPolicy(effective: true);
		$names = array_keys($engine->getFunctions());
		$this->customFunctions = array_combine(array_map(strtolower(...), $names), $names);
		$this->filters = $engine->getFilters();
		$this->constantsWarned = false;
	}


	public function getTags(): array
	{
		return [
			'sandbox' => Nodes\SandboxNode::create(...),
		];
	}


	public function getPasses(): array
	{
		return $this->policy
			? ['sandbox' => self::order($this->processPass(...), before: '*')]
			: [];
	}


	public function beforeRender(Template $template): void
	{
		$engine = $template->getEngine();
		if ($policy = $engine->getPolicy()) {
			$engine->addProvider('sandbox', new RuntimeChecker($policy, array_change_key_case($engine->getFunctions())));
		}
	}


	public function getCacheKey(Engine $engine): mixed
	{
		$policy = $engine->getPolicy(effective: true);
		if (!$policy) {
			return false;
		} elseif (method_exists($policy, 'getCacheSignature')) {
			$signature = $policy->getCacheSignature();
		} else {
			$signature = null;
			trigger_error(
				$policy::class
				. ' should implement getCacheSignature(), otherwise its instances with different rules share compiled templates.',
				E_USER_DEPRECATED,
			);
		}

		return [
			$policy::class,
			$signature,
			array_map(RuntimeChecker::getFilteredType(...), $engine->getFilters()), // the types decide which checks are compiled
		];
	}


	private function processPass(TemplateNode $node): void
	{
		(new NodeTraverser)->traverse($node, $this->accessVisitor(...), $this->sandboxVisitor(...));
	}


	/**
	 * Marks the array elements that are written to or tested, the others are read.
	 */
	private function accessVisitor(Node $node): void
	{
		$mark = function (?Node &$node, string $mode): void {
			if ($node instanceof Expression\ArrayAccessNode) {
				$node = new Nodes\ArrayAccessNode($node, $mode);
			}
		};

		if ($node instanceof Expression\AssignNode) {
			$mark($node->var, Nodes\ArrayAccessNode::Write);
			if ($node->byRef) {
				$mark($node->expr, Nodes\ArrayAccessNode::ReadWrite);
			}

		} elseif (
			$node instanceof Expression\AssignOpNode
			|| $node instanceof Expression\PreOpNode
			|| $node instanceof Expression\PostOpNode
		) {
			$mark($node->var, Nodes\ArrayAccessNode::ReadWrite);

		} elseif ($node instanceof Php\ListItemNode) {
			if ($node->byRef) {
				throw new SecurityViolationException('Destructuring by reference is not allowed.', $node->position);
			}
			$mark($node->value, Nodes\ArrayAccessNode::Write);

		} elseif ($node instanceof Php\ArrayItemNode && $node->byRef) {
			$mark($node->value, Nodes\ArrayAccessNode::ReadWrite);

		} elseif ($node instanceof Latte\Essential\Nodes\ForeachNode) {
			$mark($node->key, Nodes\ArrayAccessNode::Write);
			$mark($node->value, Nodes\ArrayAccessNode::Write);
			if ($node->byRef) {
				$mark($node->expression, Nodes\ArrayAccessNode::ReadWrite);
			}

		} elseif ($node instanceof Latte\Essential\Nodes\CaptureNode) {
			$mark($node->variable, Nodes\ArrayAccessNode::Write);

		} elseif ($node instanceof Expression\IssetNode) {
			foreach ($node->vars as &$var) {
				$mark($var, Nodes\ArrayAccessNode::ReadQuietly);
			}

		} elseif ($node instanceof Expression\EmptyNode) {
			$mark($node->expr, Nodes\ArrayAccessNode::ReadQuietly);

		} elseif ($node instanceof Expression\BinaryOpNode && $node->operator === '??') {
			$mark($node->left, Nodes\ArrayAccessNode::ReadQuietly);
		}
	}


	private function sandboxVisitor(Node $node): Node
	{
		assert($this->policy !== null);
		if ($node instanceof Expression\VariableNode) {
			if (!is_string($node->name)) {
				throw new SecurityViolationException('Forbidden variable variables.', $node->position);
			} elseif (in_array($node->name, self::ForbiddenVariables, true)) {
				throw new SecurityViolationException("Forbidden variable \${$node->name}.", $node->position);
			}

			return $node;

		} elseif ($node instanceof Latte\Compiler\Nodes\PrintNode && !$node->modifier->escape) {
			throw new SecurityViolationException('Filter |noescape is not allowed.', $node->modifier->position);

		} elseif ($node instanceof Php\ModifierNode) {
			return new Nodes\ModifierNode($node);

		} elseif ($node instanceof Html\ExpressionAttributeNode) {
			return new Nodes\ExpressionAttributeNode($node);

		} elseif ($node instanceof Latte\Essential\Nodes\NAttrNode) {
			$node->args = new Nodes\NAttrArgumentsNode($node->args);
			return $node;

		} elseif ($node instanceof Expression\NewNode) {
			throw new SecurityViolationException("Forbidden keyword 'new'", $node->position);

		} elseif (
			$node instanceof Expression\FunctionCallNode
			&& $node->name instanceof Php\NameNode
		) {
			if (!$this->policy->isFunctionAllowed((string) $node->name)) {
				throw new SecurityViolationException("Function $node->name() is not allowed.", $node->position);
			}

			$custom = $this->customFunctions[strtolower($node->name->name)] ?? null;
			$name = $custom ?? (string) $node->name;
			if ($custom !== null) { // PHP does not distinguish case, so it would call its own function of that name
				$node->name = new Php\NameNode($custom, $node->name->kind, $node->name->position);
			} else {
				RuntimeChecker::checkForbiddenFunction($name, $node->position);
			}

			if ($node->isPartialApplication()) {
				return new Expression\AuxiliaryNode(
					fn(PrintContext $context, Node ...$args) => '$this->global->sandbox->closure('
						. $context->encodeString($name) . ($custom ? ', $this' : '') . ')'
						. (($args = $context->implode($args)) === '...' ? '' : "($args)"),
					$node->args,
				);

			} elseif ($node->args) {
				/** @var non-empty-array<Php\ArgumentNode> $args */
				$args = $node->args;
				$node->args = $this->guardArguments(
					$args,
					fn(PrintContext $context) => ($custom ? 'functionArgs(' : 'args(') . $context->encodeString($name),
				);
			}

			return $node;

		} elseif ($node instanceof Php\FilterNode) {
			$name = (string) $node->name;
			if (!$this->policy->isFilterAllowed($name)) {
				throw new SecurityViolationException("Filter |$name is not allowed.", $node->position);

			} elseif (isset($this->filters[$name])) {
				RuntimeChecker::checkFilter($name, $this->filters[$name], $node->position);
			}

			if ($node->args || !isset($this->filters[$name])) { // a filter from a loader is known at runtime
				$node->args = $this->guardArguments(
					$node->args,
					fn(PrintContext $context) => 'filterArgs($this->filters, ' . $context->encodeString($name),
				);
			}

			return !isset($this->filters[$name]) || RuntimeChecker::readsFilteredValue($this->filters[$name])
				? new Nodes\FilterNode($node)
				: $node;

		} elseif (($node instanceof Php\ArgumentNode || $node instanceof Php\ArrayItemNode) && $node->unpack) {
			$node->value = new Expression\AuxiliaryNode(
				fn(PrintContext $context, Node $expr) => '$this->global->sandbox->iterable(' . $expr->print($context) . ')',
				[$node->value],
			);
			return $node;

		} elseif ($node instanceof Expression\BinaryOpNode && $node->operator === '|>') {
			return new Expression\AuxiliaryNode(
				fn(PrintContext $context, Node ...$args) => '$this->global->sandbox->pipe(' . $context->implode($args) . ')',
				[$node->left, $node->right],
			);

		} elseif ($node instanceof Expression\ConstantFetchNode) {
			if (!in_array(strtolower($node->name->name), ['true', 'false', 'null', '__line__'], true)) {
				$this->checkConstant(null, (string) $node->name, $node->position);
			}
			return $node;

		} elseif ($node instanceof Expression\ClassConstantFetchNode) {
			if ($node->name instanceof Php\IdentifierNode && strcasecmp($node->name->name, 'class') === 0) {
				return $node;
			} elseif ($node->class instanceof Php\NameNode && $node->name instanceof Php\IdentifierNode) {
				$this->checkConstant((string) $node->class, $node->name->name, $node->position);
				return $node;
			}
			$this->warnConstants();
			return new Nodes\ClassConstantFetchNode($node);

		} elseif ($node instanceof Expression\ArrayAccessNode) {
			return $node instanceof Nodes\ArrayAccessNode ? $node : new Nodes\ArrayAccessNode($node);

		} elseif ($node instanceof Expression\AssignNode) {
			if ($node->var instanceof Php\ListNode) {
				$node->var = new Nodes\ListNode($node->var);
			}
			return new Nodes\AssignNode($node);

		} elseif ($node instanceof Expression\AssignOpNode) {
			return new Nodes\AssignOpNode($node);

		} elseif ($node instanceof Expression\CloneNode) {
			$node->expr = new Expression\AuxiliaryNode(
				fn(PrintContext $context, Node $expr) => '$this->global->sandbox->cloneable(' . $expr->print($context) . ')',
				[$node->expr],
			);
			return $node;

		} elseif ($node instanceof Expression\CastNode && strtolower($node->type) === 'array') {
			return new Expression\AuxiliaryNode(
				fn(PrintContext $context, Node $expr) => '$this->global->sandbox->castToArray(' . $expr->print($context) . ')',
				[$node->expr],
			);

		} elseif ($node instanceof Latte\Essential\Nodes\ForeachNode) {
			$method = $node->byRef && $node->expression->isWritable() ? 'iterableByRef' : 'iterable';
			$node->expression = new Expression\AuxiliaryNode(
				fn(PrintContext $context, Node $expr) => '$this->global->sandbox->' . $method . '(' . $expr->print($context) . ')',
				[$node->expression],
			);
			if ($node->value instanceof Php\ListNode) {
				$node->value = new Nodes\ListNode($node->value);
			}
			return $node;

		} elseif ($node instanceof Expression\PropertyFetchNode
			|| $node instanceof Expression\StaticPropertyFetchNode
			|| $node instanceof Expression\FunctionCallNode
			|| $node instanceof Expression\MethodCallNode
			|| $node instanceof Expression\StaticMethodCallNode
		) {
			$class = namespace\Nodes::class . strrchr($node::class, '\\');
			$result = new $class($node);
			assert($result instanceof Node);
			return $result;

		} else {
			return $node;
		}
	}


	private function checkConstant(?string $class, string $name, ?Position $position): void
	{
		assert($this->policy !== null);
		if (!method_exists($this->policy, 'isConstantAllowed')) {
			$this->warnConstants();

		} elseif (!$this->policy->isConstantAllowed($class, $name)) {
			throw new SecurityViolationException('Constant ' . ($class === null ? '' : "$class::") . "$name is not allowed.", $position);
		}
	}


	private function warnConstants(): void
	{
		assert($this->policy !== null);
		if (!$this->constantsWarned && !method_exists($this->policy, 'isConstantAllowed')) {
			$this->constantsWarned = true;
			trigger_error(
				$this->policy::class . ' should implement isConstantAllowed(), without it templates can read all constants.',
				E_USER_DEPRECATED,
			);
		}
	}


	/**
	 * Routes the arguments through a method of the runtime checker, whose beginning is printed by $call.
	 * @param  Php\ArgumentNode[]  $args
	 * @param  \Closure(PrintContext): string  $call
	 * @return Php\ArgumentNode[]
	 */
	private function guardArguments(array $args, \Closure $call): array
	{
		$guard = new Expression\AuxiliaryNode(
			fn(PrintContext $context, Php\ArgumentNode ...$args) => '$this->global->sandbox->'
				. $call($context) . ', ' . $context->argumentsAsArray($args) . ')',
			$args,
		);
		return [new Php\ArgumentNode($guard, unpack: true)];
	}


	/**
	 * Prints a property or method name for a check and for the access that follows it,
	 * evaluating a dynamic name and, with $toString, converting it to string once.
	 * @return array{string, string}
	 * @internal
	 */
	public static function printCheckedMember(
		PrintContext $context,
		Php\IdentifierNode|Php\NameNode|Php\ExpressionNode $name,
		bool $toString = false,
	): array
	{
		if ($name instanceof Php\NameNode || $name instanceof Php\IdentifierNode) {
			return [$context->encodeString((string) $name), $context->checkName($name)];
		} elseif ($name instanceof Php\Scalar\StringNode) {
			$string = $name->print($context);
			return [$string, '{' . $string . '}'];
		}

		$var = '$ʟ_name' . $context->generateId();
		return [$context->format("$var = %node", $toString ? new Expression\CastNode('string', $name) : $name), '{' . $var . '}'];
	}
}
