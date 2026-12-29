<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte;

use function count, is_array, is_int, is_object, is_string, strlen;
use const PHP_VERSION_ID;


/**
 * Latte helpers.
 * @internal
 */
class Helpers
{
	/**
	 * Finds the best suggestion.
	 * @param  string[]  $items
	 */
	public static function getSuggestion(array $items, string $value): ?string
	{
		$best = null;
		$min = (strlen($value) / 4 + 1) * 10 + .1;
		foreach (array_unique($items) as $item) {
			if (($len = levenshtein($item, $value, 10, 11, 10)) > 0 && $len < $min) {
				$min = $len;
				$best = $item;
			}
		}

		return $best;
	}


	/**
	 * Returns a reflection object for the given callable.
	 * Intentionally without callable type hint to avoid unhelpful error messages.
	 */
	public static function toReflection(mixed $callable): \ReflectionFunctionAbstract
	{
		if (is_string($callable) && strpos($callable, '::')) {
			return PHP_VERSION_ID < 80300
				? new \ReflectionMethod($callable)
				: \ReflectionMethod::createFromMethodName($callable);
		} elseif (is_array($callable)) {
			return new \ReflectionMethod($callable[0], $callable[1]);
		} elseif (is_object($callable) && !$callable instanceof \Closure) {
			return new \ReflectionMethod($callable, '__invoke');
		} else {
			return new \ReflectionFunction($callable);
		}
	}


	/**
	 * Sorts items by before/after ordering constraints defined as \stdClass objects.
	 * @param  array<string, mixed|\stdClass>  $list
	 * @return array<string, mixed|\stdClass>
	 */
	public static function sortBeforeAfter(array $list): array
	{
		$names = array_keys($list);

		// Build adjacency list and in-degree count
		// Edge A → B means "A must come before B"
		$graph = array_fill_keys($names, []);
		$inDegree = array_fill_keys($names, 0);

		foreach ($list as $name => $info) {
			if (!$info instanceof \stdClass) {
				continue;
			}

			// "before: X" means this node → X (this comes before X)
			foreach ((array) ($info->before ?? []) as $target) {
				if ($target === '*') {
					foreach ($names as $other) {
						if ($other !== $name && !in_array($other, $graph[$name], true)) {
							$graph[$name][] = $other;
							$inDegree[$other]++;
						}
					}
				} elseif (isset($list[$target]) && $target !== $name) {
					if (!in_array($target, $graph[$name], true)) {
						$graph[$name][] = $target;
						$inDegree[$target]++;
					}
				}
			}

			// "after: X" means X → this node (X comes before this)
			foreach ((array) ($info->after ?? []) as $target) {
				if ($target === '*') {
					foreach ($names as $other) {
						if ($other !== $name && !in_array($name, $graph[$other], true)) {
							$graph[$other][] = $name;
							$inDegree[$name]++;
						}
					}
				} elseif (isset($list[$target]) && $target !== $name) {
					if (!in_array($name, $graph[$target], true)) {
						$graph[$target][] = $name;
						$inDegree[$name]++;
					}
				}
			}
		}

		// Kahn's algorithm
		$queue = [];
		foreach ($names as $name) {
			if ($inDegree[$name] === 0) {
				$queue[] = $name;
			}
		}

		$result = [];
		while ($queue) {
			$node = array_shift($queue);
			$result[$node] = $list[$node];

			foreach ($graph[$node] as $neighbor) {
				$inDegree[$neighbor]--;
				if ($inDegree[$neighbor] === 0) {
					$queue[] = $neighbor;
				}
			}
		}

		if (count($result) !== count($list)) {
			$cycle = array_diff($names, array_keys($result));
			throw new \LogicException('Circular dependency detected among: ' . implode(', ', $cycle));
		}

		return $result;
	}


	/**
	 * Removes null values from the array and re-indexes it.
	 * @param  mixed[]  $items
	 */
	#[\Deprecated('use Node::walk(), which prunes even when the traversal is cut short', since: '3.1.9')]
	public static function removeNulls(array &$items): void
	{
		$items = array_values(array_filter($items, fn($item) => $item !== null));
	}


	/**
	 * Attempts to map the compiled template to the source.
	 * @return array{name: ?string, line: ?int, column: ?int}|null
	 */
	public static function mapCompiledToSource(string $compiledFile, ?int $compiledLine = null): ?array
	{
		if (!Runtime\Cache::isCacheFile($compiledFile)) {
			return null;
		}

		$content = file_get_contents($compiledFile);
		if ($content === false) {
			return null;
		}
		$name = preg_match('#^/\*\* source: (\S.+) \*/#m', $content, $m) ? $m[1] : null;
		$position = $compiledLine ? self::findSourcePosition($content, $compiledLine) : null;
		$line = $position?->line;
		$column = $position?->column ?: null;
		return $name || $line ? compact('name', 'line', 'column') : null;
	}


	/**
	 * Finds the position in the template that the line of the compiled code comes from.
	 */
	public static function findSourcePosition(string $code, int $line): ?Compiler\Position
	{
		return preg_match('~/\* pos (\d+)(?::(\d+))? \*/~', explode("\n", $code)[$line - 1] ?? '', $m)
			? new Compiler\Position((int) $m[1], (int) ($m[2] ?? 0))
			: null;
	}


	/**
	 * Tries to guess the template being compiled or rendered from the backtrace and returns the position in it
	 * as a string like "in 'path/to/template.latte' on line 42", or null. The $position is used while compiling,
	 * where the backtrace cannot tell the line.
	 */
	public static function guessTemplatePosition(?Compiler\Position $position = null): ?string
	{
		$name = null;
		foreach (debug_backtrace() as $item) {
			if (($item['object'] ?? null) instanceof Engine && $item['function'] === 'compile' && is_string($item['args'][0] ?? null)) {
				$name = $item['object']->getLoader()->getUniqueId($item['args'][0]);
				break;
			} elseif (isset($item['file']) && ($source = self::mapCompiledToSource($item['file'], $item['line'] ?? null))) {
				$name = $source['name'];
				$position = $source['line'] ? new Compiler\Position($source['line'], $source['column'] ?? 0) : null;
				break;
			}
		}

		$res = [];
		if ($name && ($file = self::shortenTemplateFile($name))) {
			$res[] = "in '$file'";
		}
		if ($position) {
			$res[] = (string) $position;
		}
		return $res ? implode(' ', $res) : null;
	}


	/**
	 * Shortens the path of a template file for messages, returns null if $name is not a file.
	 */
	public static function shortenTemplateFile(string $name): ?string
	{
		return !str_contains($name, "\0") && @is_file($name) // @ - may trigger error
			? str_replace(dirname($name, 2), '...', $name)
			: null;
	}


	/**
	 * Resolves template parameters without $this and internal variables. Public properties of an object
	 * are extracted as variables and its annotated methods are registered as filters/functions.
	 * @param  object|mixed[]  $params
	 * @param  bool  $positional  keeps parameters with numeric names, i.e. arguments of a rendered block
	 * @return array<string, mixed>
	 */
	public static function resolveParams(Engine $engine, object|array $params, bool $positional = true): array
	{
		if (is_array($params)) {
			return self::removeReservedParams($params, $positional);
		}

		['filters' => $filters, 'functions' => $functions, 'hooked' => $hooked] = self::inspectParamsClass($params::class);
		foreach ($filters as $name) {
			$engine->addFilter($name, $params->$name(...));
		}

		foreach ($functions as $name) {
			$engine->addFunction($name, $params->$name(...));
		}

		$res = get_object_vars($params);
		foreach ($hooked as $name) {
			$res[$name] = $params->$name;
		}

		return self::removeReservedParams($res, $positional);
	}


	/**
	 * Names may come from outside (e.g. from a URL) and a template cannot read these variables anyway.
	 * @param  mixed[]  $params
	 * @return mixed[]
	 */
	private static function removeReservedParams(array $params, bool $positional): array
	{
		foreach ($params as $name => $_) {
			if (is_int($name) ? !$positional : $name === 'this' || str_starts_with($name, 'ʟ_')) {
				unset($params[$name]);
			}
		}

		return $params;
	}


	/**
	 * Returns names of methods annotated as filters/functions and of virtual properties with a get hook.
	 * The reflection scan is memoized, because it is the same for every instance of the class.
	 * @param  class-string  $class
	 * @return array{filters: list<string>, functions: list<string>, hooked: list<string>}
	 */
	private static function inspectParamsClass(string $class): array
	{
		static $cache = [];
		if (isset($cache[$class])) {
			return $cache[$class];
		}

		$rc = new \ReflectionClass($class);
		$res = ['filters' => [], 'functions' => [], 'hooked' => []];
		foreach ($rc->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getAttributes(Attributes\TemplateFilter::class)) {
				$res['filters'][] = $method->name;
			}

			if ($method->getAttributes(Attributes\TemplateFunction::class)) {
				$res['functions'][] = $method->name;
			}
		}

		if (PHP_VERSION_ID >= 80400) {
			foreach ($rc->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
				if ($property->isVirtual() && $property->hasHook(\PropertyHookType::Get)) {
					$res['hooked'][] = $property->getName();
				}
			}
		}

		return $cache[$class] = $res;
	}
}
