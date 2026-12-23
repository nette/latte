<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Loaders;

use Latte;


/**
 * Template loader.
 */
class FileLoader implements Latte\Loader
{
	protected ?string $baseDir = null;


	/**
	 * @param  ?string  $baseDir  absolute path to the directory that templates cannot leave
	 */
	public function __construct(?string $baseDir = null)
	{
		if ($baseDir !== null && !preg_match('#([a-z]:)?[/\\\]|[a-z][a-z0-9+.-]+://#Ai', $baseDir)) {
			throw new \InvalidArgumentException("Base directory must be an absolute path, '$baseDir' given.");
		}

		$this->baseDir = $baseDir === null ? null : $this->normalizePath("$baseDir/");
	}


	/**
	 * Returns template source code.
	 */
	public function getContent(string $fileName): string
	{
		$file = $this->baseDir . $fileName;
		if ($this->baseDir) {
			$path = $this->normalizePath($file);
			if (!str_starts_with($path, $this->baseDir)) {
				throw new Latte\RuntimeException("Template '$file' is not within the allowed path '{$this->baseDir}'.");
			}
			$file = $path; // the checked path is the one that is read
		}

		if (!is_file($file)) {
			throw new Latte\TemplateNotFoundException("Missing template file '$file'.");

		} elseif ($this->isExpired($fileName, time())) {
			if (@touch($file) === false) { // @ is escalated to warning
				trigger_error(
					"File's modification time is in the future. Cannot update it: " . error_get_last()['message'],
					E_USER_WARNING,
				);
			}
		}

		return file_get_contents($file);
	}


	public function isExpired(string $file, int $time): bool
	{
		return false;
	}


	/**
	 * Returns referred template name.
	 */
	public function getReferredName(string $file, string $referringFile): string
	{
		if ($this->baseDir || !preg_match('#/|\\\|[a-z]:|phar:#iA', $file)) {
			$file = $this->normalizePath($referringFile . '/../' . $file);
		}

		return $file;
	}


	/**
	 * Returns unique identifier for caching.
	 */
	public function getUniqueId(string $file): string
	{
		return $this->baseDir . strtr($file, '/', DIRECTORY_SEPARATOR);
	}


	protected static function normalizePath(string $path): string
	{
		preg_match('#^([a-z]:|phar://.+?/|[a-z][a-z0-9+.-]+://)?(.*)#is', $path, $m);
		$path = preg_replace('#(?<!^)/{2,}#', '/', strtr($m[2], '\\', '/')); // an empty part would stop '..'
		$res = [];
		foreach (explode('/', $path) as $part) {
			if ($part === '..' && $res && end($res) !== '..' && end($res) !== '') {
				array_pop($res);
			} elseif ($part !== '.') {
				$res[] = $part;
			}
		}

		return $m[1] . implode(DIRECTORY_SEPARATOR, $res);
	}
}
