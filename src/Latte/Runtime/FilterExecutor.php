<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Runtime;

use Latte;
use Latte\{ContentType, Helpers};


/**
 * Filter executor.
 * @internal
 */
#[\AllowDynamicProperties]
class FilterExecutor
{
	/** @var array<callable> */
	private array $_dynamic = [];

	/** @var array<string, array{callable, ?bool}> */
	private array $_static = [];


	/**
	 * Registers run-time filter.
	 */
	public function add(?string $name, callable $callback): static
	{
		if ($name === null) {
			array_unshift($this->_dynamic, $callback);
		} else {
			$this->_static[$name] = [$callback, null];
			unset($this->$name);
		}

		return $this;
	}


	/**
	 * Returns all run-time filters.
	 * @return array<string, callable>
	 */
	public function getAll(): array
	{
		return array_combine(array_keys($this->_static), array_column($this->_static, 0));
	}


	/**
	 * Returns the named filter as a simple callable (without FilterInfo context argument).
	 */
	public function __get(string $name): callable
	{
		[$callback, $infoAware] = $this->prepareFilter($name);
		return $this->$name = $infoAware
			? fn(...$args) => $this->callInfoAwareAsClassic($callback, ...$args)
			: $callback;
	}


	/**
	 * Calls filter with FilterInfo.
	 */
	public function filterContent(string $name, FilterInfo $info, mixed ...$args): mixed
	{
		$markup = in_array($info->contentType, [ContentType::Html, 'html/attr/html', 'html/rcdata', ContentType::Xml], true);
		$type = Latte\Runtime\Helpers::getTrustedType($args[0]);
		if ($type === ContentType::Html ? $markup : $type !== null && $type === $info->contentType) {
			$args[0] = (string) $args[0];
		}

		[$callback, $infoAware] = $this->prepareFilter($name);
		if ($infoAware) {
			array_unshift($args, $info);
			$res = $callback(...$args);
			return $res instanceof HtmlStringable && $info->contentType === ContentType::Html
				? (string) $res
				: $res;
		}

		// classic filter
		if ($info->contentType !== ContentType::Text) {
			throw new Latte\RuntimeException("Filter |$name is called with incompatible content type " . strtoupper($info->contentType ?? 'NULL')
				. ($markup ? ', try to prepend |stripHtml.' : '.'));
		}

		$res = $callback(...$args);
		if ($res instanceof HtmlStringable) {
			trigger_error("Filter |$name should be changed to content-aware filter.");
			$info->contentType = ContentType::Html;
			$res = $res->__toString();
		}

		return $res;
	}


	/**
	 * @return array{callable, bool}
	 */
	private function prepareFilter(string $name): array
	{
		if (isset($this->_static[$name])) {
			$this->_static[$name][1] ??= $this->isInfoAware($this->_static[$name][0]);
			return $this->_static[$name];
		}

		foreach ($this->_dynamic as $loader) {
			if ($callback = $loader($name)) {
				return $this->_static[$name] = [$callback, $this->isInfoAware($callback)];
			}
		}

		$hint = ($t = Helpers::getSuggestion(array_keys($this->_static), $name))
			? ", did you mean '$t'?"
			: '.';
		throw new \LogicException("Filter '$name' is not defined or not allowed here$hint");
	}


	private function isInfoAware(callable $filter): bool
	{
		$params = Helpers::toReflection($filter)->getParameters();
		return $params && (string) $params[0]->getType() === FilterInfo::class;
	}


	/**
	 * Passes trusted content as a string of its content type and wraps the result in the class of the resulting type.
	 */
	private function callInfoAwareAsClassic(callable $filter, mixed ...$args): mixed
	{
		$info = new FilterInfo(Latte\Runtime\Helpers::getTrustedType($args[0]));
		if ($info->contentType !== null) {
			$args[0] = (string) $args[0];
		}

		$res = $filter($info, ...$args);
		$class = Latte\Runtime\Helpers::getTrustedClass($info->contentType);
		return $class ? new $class($res) : $res;
	}
}
