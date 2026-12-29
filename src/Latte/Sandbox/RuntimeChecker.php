<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox;

use Latte;
use Latte\Runtime\{FilterExecutor, FilterInfo, FunctionExecutor, Template};
use Nette;
use function array_key_exists, count, is_array, is_int, is_object, is_string;
use const PHP_VERSION_ID;


/** @internal */
final readonly class RuntimeChecker
{
	/** filter => [position => parameter] of parameters naming the property the filter reads */
	private const FilterPropertyParams = [
		'sort' => [1 => 'by', 2 => 'byKey'],
		'group' => [0 => 'by'],
	];

	/** PHP functions calling a callback that cannot be recognized by the type of a parameter, or only passing a call on */
	private const ForbiddenFunctions = [
		'array_diff_uassoc', 'array_diff_ukey', 'array_intersect_uassoc', 'array_intersect_ukey',
		'array_udiff', 'array_udiff_assoc', 'array_udiff_uassoc',
		'array_uintersect', 'array_uintersect_assoc', 'array_uintersect_uassoc',
		'call_user_func', 'call_user_func_array', 'forward_static_call', 'forward_static_call_array',
		'filter_input', 'filter_input_array', 'filter_var', 'filter_var_array',
		'ob_start', 'preg_replace_callback_array',
	];


	public function __construct(
		public Latte\Policy $policy,
		/** @var array<string, callable>  names are in lowercase */
		private array $functions = [],
		private \stdClass $held = new \stdClass,
	) {
	}


	/**
	 * Calls a function after verifying it is allowed by the policy.
	 * @param  array<mixed>  $args
	 */
	public function call(mixed $callable, array $args): mixed
	{
		$callable = $this->resolveCallable($callable);
		return $callable(...$this->args($callable, $args));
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
	 * Returns the callable as a Closure after verifying it is allowed by the policy. When it takes a callback itself
	 * or reads objects, the closure verifies its arguments.
	 */
	public function closure(mixed $callable, ?Template $template = null): \Closure
	{
		$callable = $this->resolveCallable($callable, $template);
		return array_filter(self::getParameters($callable), fn($param) => self::acceptsCallback($param) || self::readsObject($param))
			? fn(mixed ...$args): mixed => $callable(...$this->args($callable, $args))
			: $callable(...);
	}


	/**
	 * Validates arguments for parameters that accept a callback or whose type says that the function iterates or counts
	 * the object, and returns all the arguments. The others are data.
	 * @param  mixed[]  $args
	 * @param  int  $skip  number of leading parameters that are not in the arguments
	 * @return mixed[]
	 */
	public function args(mixed $callable, array $args, int $skip = 0): array
	{
		$params = $args ? self::getParameters($callable) : [];
		$last = end($params);
		$rest = $last && $last->isVariadic() ? $last : null;
		$names = array_column($params, null, 'name');
		foreach ($args as $key => $arg) {
			$param = (is_int($key) ? $params[$key + $skip] ?? null : $names[$key] ?? null) ?? $rest;
			if (!$param || $arg === null) {
				continue;
			} elseif (is_object($arg)) {
				$this->checkReading($param, $arg);
			}

			if (!self::acceptsCallback($param)) {
				continue;
			} elseif ($arg instanceof \Stringable && !is_callable($arg) && !self::acceptsObject($param, $arg)) {
				$args[$key] = $arg = (string) $arg; // PHP would convert it after the check
			}

			if (!$param->getType() instanceof \ReflectionUnionType || is_callable($arg)) { // otherwise it is a value of another type
				$args[$key] = $this->closure($arg);
			}
		}

		return $args;
	}


	/**
	 * Same as args() for a function registered in the engine.
	 * @param  mixed[]  $args
	 * @return mixed[]
	 */
	public function functionArgs(string $name, array $args): array
	{
		$function = $this->functions[strtolower($name)];
		return $this->args($function, $args, FunctionExecutor::isTemplateAware($function) ? 1 : 0);
	}


	/**
	 * Same as args() for a filter. A property name is replaced with a closure that reads the property allowed by the policy.
	 * @param  mixed[]  $args
	 * @return mixed[]
	 */
	public function filterArgs(FilterExecutor $filters, string $filter, array $args): array
	{
		foreach (self::FilterPropertyParams[$filter] ?? [] as $pos => $param) {
			$key = array_key_exists($param, $args) ? $param : $pos;
			$by = $args[$key] ?? null;
			$by = $by instanceof \Stringable ? (string) $by : $by; // PHP would convert it after the check
			if (is_string($by) || is_int($by)) {
				$args[$key] = fn(mixed $item): mixed => is_array($item) ? $item[$by] : $this->prop($item, $by)->$by;
			}
		}

		[$callback, $infoAware] = $filters->prepareFilter($filter);
		self::checkFilter($filter, $callback);
		return $this->args($callback, $args, $infoAware ? 2 : 1);
	}


	/**
	 * Validates that the filter may iterate or count the filtered value and returns it.
	 */
	public function filterValue(FilterExecutor $filters, string $filter, mixed $value): mixed
	{
		$param = is_object($value)
			? self::getFilteredParameter($filters->prepareFilter($filter)[0])
			: null;
		if ($param) {
			$this->checkReading($param, $value);
		}

		return $value;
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
	 * Validates that iterating the value is allowed by the policy and returns it.
	 */
	public function iterable(mixed $value): mixed
	{
		if ($value instanceof \Traversable) {
			if (
				!$value instanceof \Generator // has nothing but the items
				&& !$value instanceof Latte\Essential\AuxiliaryIterator // result of a filter, whose source has been checked
			) {
				$this->method($value, $value instanceof \Iterator ? 'current' : 'getIterator');
			}

		} elseif ($value instanceof \stdClass) { // is iterated like an array
			foreach (array_keys(get_object_vars($value)) as $property) {
				$this->prop($value, $property);
			}

		} elseif (is_object($value)) {
			throw new Latte\SecurityViolationException('Iterating a ' . $value::class . ' object is not allowed.');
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


	/**
	 * Refuses a filter that would call the filtered value, as no argument carries it.
	 */
	public static function checkFilter(string $name, callable $filter, ?Latte\Compiler\Position $position = null): void
	{
		$param = self::getFilteredParameter($filter);
		if ($param && self::acceptsCallback($param)) {
			throw new Latte\SecurityViolationException(
				"Filter |$name calls the filtered value, which is not allowed in the sandbox.",
				$position,
			);
		}
	}


	/**
	 * Does the filter iterate or count the filtered value, if it is an object?
	 */
	public static function readsFilteredValue(callable $filter): bool
	{
		$param = self::getFilteredParameter($filter);
		return $param && self::readsObject($param);
	}


	public static function getFilteredType(callable $filter): string
	{
		return (string) self::getFilteredParameter($filter)?->getType();
	}


	/**
	 * Verifies that the callable is allowed by the policy and returns what to call. A name of a function means
	 * the same as in the template, so a registered one takes precedence.
	 */
	private function resolveCallable(mixed $callable, ?Template $template = null): mixed
	{
		$function = is_string($callable) ? $this->functions[strtolower(ltrim($callable, '\\'))] ?? null : null;
		if (!$function) {
			$this->checkCallable($callable);
			return $callable;

		} elseif (!$this->policy->isFunctionAllowed($callable)) {
			throw new Latte\SecurityViolationException("Calling $callable() is not allowed.");
		}

		if (!FunctionExecutor::isTemplateAware($function)) {
			return $function;
		} elseif (!$template) {
			throw new Latte\SecurityViolationException('Invalid callable.');
		}
		return fn(mixed ...$args): mixed => $function($template, ...$this->args($function, $args, 1));
	}


	/** @return list<\ReflectionParameter> */
	private static function getParameters(mixed $callable): array
	{
		try {
			return Latte\Helpers::toReflection($callable)->getParameters();
		} catch (\ReflectionException) { // method handled by __call()
			return [];
		}
	}


	private static function getFilteredParameter(callable $filter): ?\ReflectionParameter
	{
		$params = self::getParameters($filter);
		$infoAware = $params && (string) $params[0]->getType() === FilterInfo::class;
		return $params[$infoAware ? 1 : 0] ?? null;
	}


	/**
	 * Does the type of the parameter contain callable?
	 */
	private static function acceptsCallback(\ReflectionParameter $param): bool
	{
		$type = $param->getType();
		foreach ($type instanceof \ReflectionUnionType ? $type->getTypes() : [$type] as $item) {
			if ($item instanceof \ReflectionNamedType && $item->getName() === 'callable') {
				return true;
			}
		}

		return false;
	}


	private static function acceptsObject(\ReflectionParameter $param, object $object, ?\ReflectionType $type = null): bool
	{
		$type ??= $param->getType();
		$class = $param->getDeclaringClass();
		return match (true) {
			$type instanceof \ReflectionUnionType
				=> (bool) array_filter($type->getTypes(), fn($item) => self::acceptsObject($param, $object, $item)),
			$type instanceof \ReflectionIntersectionType
				=> !array_filter($type->getTypes(), fn($item) => !self::acceptsObject($param, $object, $item)),
			$type instanceof \ReflectionNamedType => match (strtolower($type->getName())) {
				'object' => true,
				'self' => (bool) $class?->isInstance($object),
				'parent' => $class?->getParentClass() && $class->getParentClass()->isInstance($object),
				default => $object instanceof ($type->getName()),
			},
			default => false,
		};
	}


	/**
	 * Does the type of the parameter say that the function iterates or counts the object?
	 */
	private static function readsObject(\ReflectionParameter $param): bool
	{
		return (bool) preg_match('~\b(iterable|Traversable|Iterator|IteratorAggregate|Countable)\b~i', (string) $param->getType());
	}


	private function checkReading(\ReflectionParameter $param, object $object): void
	{
		if ($object instanceof Latte\Essential\AuxiliaryIterator) { // result of a filter, whose source has been checked
			return;
		}

		foreach (self::getReadInterfaces($param->getType(), $object) as $interface) {
			if ($interface === \Countable::class) {
				$this->method($object, 'count');
			} else {
				$this->iterable($object);
			}
		}
	}


	/**
	 * Returns the interfaces the function will use to read the object.
	 * @return list<class-string>
	 */
	private static function getReadInterfaces(?\ReflectionType $type, object $object): array
	{
		if ($type instanceof \ReflectionNamedType) {
			return match (strtolower($type->getName())) {
				'countable' => $object instanceof \Countable ? [\Countable::class] : [],
				'iterable', 'traversable', 'iterator', 'iteratoraggregate' => $object instanceof \Traversable ? [\Traversable::class] : [],
				default => [],
			};
		}

		$alternatives = $type instanceof \ReflectionUnionType;
		$res = $alternatives || $type instanceof \ReflectionIntersectionType
			? array_map(fn($item) => self::getReadInterfaces($item, $object), $type->getTypes())
			: [];
		return $alternatives && in_array([\Countable::class], $res, true)
			? [\Countable::class] // like |length, which iterates only what cannot be counted
			: array_merge(...$res);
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

		} elseif (is_string($callable)) {
			self::checkForbiddenFunction($callable);
		}
	}


	/**
	 * Refuses a PHP function that is forbidden regardless of the policy.
	 */
	public static function checkForbiddenFunction(string $name, ?Latte\Compiler\Position $position = null): void
	{
		if (in_array(strtolower(ltrim($name, '\\')), self::ForbiddenFunctions, true)) {
			throw new Latte\SecurityViolationException(
				"Function $name() is always forbidden in the sandbox, register a custom function instead.",
				$position,
			);
		}
	}
}
