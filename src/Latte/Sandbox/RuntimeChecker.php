<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox;

use Latte;
use Nette;
use function array_key_exists, count, is_array, is_int, is_object, is_string;
use const PHP_VERSION_ID;


/** @internal */
final readonly class RuntimeChecker
{
	/** filter => [position => parameter] of parameters naming the property the filter reads */
	public const FilterPropertyParams = [
		'sort' => [1 => 'by', 2 => 'byKey'],
		'group' => [0 => 'by'],
	];


	public function __construct(
		public Latte\Policy $policy,
		private \stdClass $held = new \stdClass,
	) {
	}


	/**
	 * Calls a function after verifying it is allowed by the policy.
	 * @param  array<mixed>  $args
	 */
	public function call(mixed $callable, array $args): mixed
	{
		self::checkCallable($callable);
		self::args(...$args);
		return $callable(...$args);
	}


	/**
	 * Pipe operator |> that calls the function after verifying it is allowed by the policy.
	 */
	public function pipe(mixed $value, mixed $callable): mixed
	{
		return $this->call($callable, [$value]);
	}


	/**
	 * Validates that calling the method is allowed by the policy and returns the object.
	 */
	public function method(mixed $object, mixed $method): mixed
	{
		if (!is_object($object)) {
			return $object;

		} elseif (!is_string($method)) {
			throw new Latte\SecurityViolationException('Invalid callable.');

		} elseif (!$this->policy->isMethodAllowed($class = $object::class, $method)) {
			throw new Latte\SecurityViolationException("Calling $class::$method() is not allowed.");
		}

		return $object;
	}


	/**
	 * Returns the callable wrapped as a Closure after verifying it is allowed by the policy.
	 */
	public function closure(mixed $callable): \Closure
	{
		self::checkCallable($callable);
		return $callable(...);
	}


	/**
	 * Validates that no array argument is a disallowed callable and returns the arguments.
	 * @return mixed[]
	 */
	public function args(mixed ...$args): array
	{
		foreach ($args as $arg) {
			if (
				is_array($arg)
				&& is_callable($arg, true, $text)
				&& !$this->policy->isMethodAllowed(is_object($arg[0]) ? $arg[0]::class : $arg[0], $arg[1])
			) {
				throw new Latte\SecurityViolationException("Calling $text() is not allowed.");
			}
		}

		return $args;
	}


	/**
	 * Replaces the property name in arguments of the filter with a closure that reads the property allowed by the policy.
	 * @param  mixed[]  $args
	 * @return mixed[]
	 */
	public function filterArgs(string $filter, array $args): array
	{
		foreach (self::FilterPropertyParams[$filter] as $pos => $param) {
			$key = array_key_exists($param, $args) ? $param : $pos;
			$by = $args[$key] ?? null;
			if (is_string($by) || is_int($by)) {
				$args[$key] = fn(mixed $item): mixed => is_array($item) ? $item[$by] : $this->prop($item, $by)->$by;
			}
		}

		return $args;
	}


	/**
	 * Validates that property access is allowed by the policy and returns the object.
	 */
	public function prop(mixed $object, mixed $property): mixed
	{
		$class = is_object($object) ? $object::class : $object;
		if (is_string($class) && !$this->policy->isPropertyAllowed($class, (string) $property)) {
			throw new Latte\SecurityViolationException("Access to '$property' property on a $class object is not allowed.");
		}

		return $object;
	}


	/**
	 * Validates that reading the class constant is allowed by the policy and returns the object or class name.
	 */
	public function constant(mixed $class, string $constant): mixed
	{
		$name = is_object($class) ? $class::class : $class;
		if (
			is_string($name)
			&& strcasecmp($constant, 'class') !== 0
			&& method_exists($this->policy, 'isConstantAllowed')
			&& !$this->policy->isConstantAllowed($name, $constant)
		) {
			throw new Latte\SecurityViolationException("Constant $name::$constant is not allowed.");
		}

		return $class;
	}


	/**
	 * Validates that calling __clone() is allowed by the policy and returns the object. Cloning alone runs no code.
	 */
	public function cloneable(mixed $object): mixed
	{
		return is_object($object) && method_exists($object, '__clone')
			? $this->method($object, '__clone')
			: $object;
	}


	/**
	 * Validates that accessing an element of the value, when it is an object, is allowed by the policy and returns the value.
	 * The other arguments are only evaluated before the check.
	 */
	public function offset(mixed $value, bool $read = true, bool $write = false, mixed ...$evaluated): mixed
	{
		if ($read) {
			$this->method($value, 'offsetGet');
		}
		if ($write) {
			$this->method($value, 'offsetSet');
		}
		return $value;
	}


	/**
	 * Same as offset() for writing to an element.
	 */
	public function &offsetRef(mixed &$value, bool $read, bool $write, mixed ...$evaluated): mixed
	{
		$this->offset($value, $read, $write);
		if (is_object($value)) { // PHP writes to a copy of the element when nothing else holds the reference
			$object = $value;
			$this->held->value = &$object;
			return $object;
		}
		return $value;
	}


	/**
	 * Casts the value to array, which is not allowed for an object, as it would reveal its non-public state.
	 * @return mixed[]
	 */
	public function castToArray(mixed $value): array
	{
		if (is_object($value)) {
			throw new Latte\SecurityViolationException('Casting a ' . $value::class . ' object to array is not allowed.');
		}

		return (array) $value;
	}


	/**
	 * Same as json() for a value printed in JavaScript, where HTML is printed as a string.
	 */
	public function jsLiteral(mixed $value): mixed
	{
		return $value instanceof Nette\HtmlStringable || $value instanceof Latte\Runtime\HtmlStringable
			? $value
			: $this->json($value);
	}


	/**
	 * Validates that encoding the value to JSON reads only what the policy allows and returns the value to encode,
	 * in which every object is replaced by what JSON reads from it.
	 */
	public function json(mixed $value): mixed
	{
		return $this->checkJsonValue($value, 1);
	}


	private function checkJsonValue(mixed $value, int $depth): mixed
	{
		if ($depth > 512 && (is_array($value) || is_object($value))) {
			throw new \JsonException('Maximum stack depth exceeded', JSON_ERROR_DEPTH);

		} elseif (is_array($value)) {
			$res = []; // the elements may be references
			foreach ($value as $key => $item) {
				$res[$key] = $this->checkJsonValue($item, $depth + 1);
			}
			return $res;

		} elseif (!is_object($value)) {
			return $value;

		} elseif ($value instanceof \JsonSerializable && ($data = $this->method($value, 'jsonSerialize')->jsonSerialize()) !== $value) {
			return $this->checkJsonValue($data, $depth + 1);

		} elseif ($value instanceof \UnitEnum) { // a backed enum is encoded as its value, any other fails
			return $value;
		}

		$props = [];
		foreach ($value instanceof \Closure ? [] : $this->readProperties($value) as $name => $item) {
			$props[$name] = $this->checkJsonValue($item, $depth + 1);
		}

		return (object) $props;
	}


	/**
	 * Returns public properties of the object as JSON reads them after verifying they are allowed by the policy.
	 * @return mixed[]
	 */
	private function readProperties(object $object): array
	{
		if (PHP_VERSION_ID >= 80400) {
			(new \ReflectionObject($object))->initializeLazyObject($object);
		}

		$props = array_filter( // the cast prefixes protected and private properties with \0
			(array) $object,
			fn(int|string $name): bool => !str_starts_with((string) $name, "\0"),
			ARRAY_FILTER_USE_KEY,
		);
		$hooked = PHP_VERSION_ID < 80400 ? [] : array_filter(
			(new \ReflectionObject($object))->getProperties(\ReflectionProperty::IS_PUBLIC),
			fn(\ReflectionProperty $prop): bool => $prop->hasHook(\PropertyHookType::Get),
		);
		foreach ([...array_keys($props), ...array_column($hooked, 'name')] as $name) {
			$this->prop($object, $name);
		}

		return $hooked ? get_object_vars($object) : $props;
	}


	/**
	 * Same as json() for the value of a data-* attribute, which is encoded to JSON only as an array or stdClass.
	 */
	public function dataAttribute(mixed $value): mixed
	{
		return is_array($value) || $value instanceof \stdClass
			? $this->json($value)
			: $value;
	}


	/**
	 * Validates the values of data-* attributes of n:attr by dataAttribute() and returns the arguments.
	 * @param  mixed[]  $attrs
	 * @param  array<string, string>  $contentTypes
	 * @return mixed[]
	 */
	public function attrs(array $attrs, array $contentTypes = Latte\Runtime\HtmlHelpers::AttributeContentTypes): array
	{
		$single = $attrs === [$attrs[0] ?? null]; // n:attr="$attrs", see NAttrNode::attrs()
		$list = $single ? $attrs[0] : $attrs;
		if (!is_array($list)) {
			return $attrs;
		}

		$res = []; // the elements may be references
		foreach ($list as $name => $value) {
			$res[$name] = is_string($name) && Latte\Runtime\HtmlHelpers::classifyAttributeType($name, $contentTypes) === 'data'
				? $this->dataAttribute($value)
				: $value;
		}

		return $single ? [$res] : $res;
	}


	/**
	 * Validates that iterating the value is allowed by the policy and returns it. Iterating a plain object reads its properties.
	 */
	public function iterable(mixed $value): mixed
	{
		if (is_object($value) && !$value instanceof \Traversable) {
			foreach (array_keys(get_object_vars($value)) as $property) {
				$this->prop($value, $property);
			}
		}

		return $value;
	}


	/**
	 * Same as iterable() for foreach by reference.
	 */
	public function &iterableByRef(mixed &$value): mixed
	{
		$this->iterable($value);
		return $value;
	}


	private function checkCallable(mixed $callable): void
	{
		if (!is_callable($callable)) {
			throw new Latte\SecurityViolationException('Invalid callable.');

		} elseif (is_string($callable)) {
			$parts = explode('::', $callable);
			$allowed = count($parts) === 1
				? $this->policy->isFunctionAllowed($parts[0])
				: $this->policy->isMethodAllowed(...$parts);

		} elseif (is_array($callable)) {
			$allowed = $this->policy->isMethodAllowed(is_object($callable[0]) ? $callable[0]::class : $callable[0], $callable[1]);

		} elseif (is_object($callable)) {
			$allowed = $callable instanceof \Closure || $this->policy->isMethodAllowed($callable::class, '__invoke');

		} else {
			$allowed = false;
		}

		if (!$allowed) {
			is_callable($callable, false, $text);
			throw new Latte\SecurityViolationException("Calling $text() is not allowed.");
		}
	}
}
