<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Runtime;

use Latte;
use Latte\{ContentType, RuntimeException};
use Nette;
use function is_string;
use const JSON_HEX_AMP, JSON_HEX_APOS, JSON_HEX_TAG, JSON_INVALID_UTF8_SUBSTITUTE, JSON_THROW_ON_ERROR, JSON_UNESCAPED_SLASHES, JSON_UNESCAPED_UNICODE;


/**
 * Template runtime helpers.
 * @internal
 */
class Helpers
{
	/**
	 * Ensures the value is a string or returns null.
	 * @return ($value is string ? string : null)
	 */
	public static function stringOrNull(mixed $value): ?string
	{
		return is_string($value) ? $value : null;
	}


	/**
	 * Escapes string for use inside CSS template.
	 */
	public static function escapeCss(mixed $s): string
	{
		// http://www.w3.org/TR/2006/WD-CSS21-20060411/syndata.html#q6
		$s = addcslashes((string) $s, "\x00..\x1F!\"#$%&'()*+,./:;<=>?@[\\]^`{|}~");
		return strtr($s, ['\<' => '\3C ', '\&' => '\26 ']); // a tag and an entity inside <svg>
	}


	/**
	 * Escapes variables for use inside <script>. Characters with a meaning outside the literal are written as codes.
	 */
	public static function escapeJs(mixed $s): string
	{
		if ($s instanceof HtmlStringable || $s instanceof Nette\HtmlStringable) {
			$s = $s->__toString();
		}

		$json = json_encode(
			$s,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS
			| JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
		);
		return str_replace(['`', '$', '*/'], ['\u0060', '\u0024', '*\/'], $json);
	}


	/**
	 * Escapes string for use inside iCal template.
	 */
	public static function escapeICal(mixed $s): string
	{
		// https://www.ietf.org/rfc/rfc5545.txt
		$s = str_replace("\r", '', (string) $s);
		$s = preg_replace('#[\x00-\x08\x0B-\x1F]#', "\u{FFFD}", (string) $s);
		return addcslashes($s, "\";\\,:\n");
	}


	/**
	 * Converts content between content types.
	 */
	public static function convertTo(FilterInfo $info, string $dest, string|HtmlStringable $s): string
	{
		if ($s instanceof HtmlStringable) {
			$info->contentType = ContentType::Html;
			$s = $s->__toString();
		}

		$source = $info->contentType ?: ContentType::Text;
		if ($source === $dest) {
			return $s;
		} elseif ($conv = Latte\Compiler\Escaper::getConvertor($source, $dest)) {
			$info->contentType = $dest;
			return $conv($s);
		} else {
			throw new RuntimeException('Filters: unable to convert content type ' . strtoupper($source) . ' to ' . strtoupper($dest));
		}
	}


	/**
	 * Checks that arguments passed to another template or block do not set internal variables.
	 * @param  array<mixed>  $args
	 * @return array<mixed>
	 */
	public static function checkArguments(array $args): array
	{
		foreach (array_keys($args) as $name) {
			if (is_string($name) && str_starts_with($name, 'ʟ_')) {
				throw new RuntimeException("Forbidden variable \$$name.");
			}
		}

		return $args;
	}


	public static function nop(mixed $s): string
	{
		return (string) $s;
	}
}
