<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Runtime;

use Latte;
use Latte\{ContentType, RuntimeException};
use Nette;
use function is_string, sprintf;
use const JSON_INVALID_UTF8_SUBSTITUTE, JSON_THROW_ON_ERROR, JSON_UNESCAPED_SLASHES, JSON_UNESCAPED_UNICODE;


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
		return addcslashes((string) $s, "\x00..\x1F!\"#$%&'()*+,./:;<=>?@[\\]^`{|}~");
	}


	/**
	 * Escapes variables for use inside <script>.
	 */
	public static function escapeJs(mixed $s): string
	{
		if ($s instanceof HtmlStringable || $s instanceof Nette\HtmlStringable) {
			$s = $s->__toString();
		}

		$json = json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
		return str_replace([']]>', '<!', '</'], [']]\u003E', '\u003C!', '<\/'], $json);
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
	public static function convertTo(FilterInfo $info, string $dest, string $s): string
	{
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
	 * Converts trusted content into the context like an included template of its type, or returns null for a value
	 * left to the escaper. An HTML object is converted into $htmlContext, when given.
	 */
	public static function convertTrusted(mixed $value, string $context, ?string $htmlContext = null): ?string
	{
		if (!$value instanceof \Stringable) {
			return null;
		}

		if ($value instanceof HtmlStringable || $value instanceof Nette\HtmlStringable) {
			return self::convertHtml($value, $htmlContext ?? $context);
		}

		$type = match (true) {
			$value instanceof TrustedJavaScript => ContentType::JavaScript,
			$value instanceof TrustedCss => ContentType::Css,
			$value instanceof TrustedXml => ContentType::Xml,
			default => null,
		};
		if ($type === null) {
			return null;
		}

		$convertor = Latte\Compiler\Escaper::getConvertor($type, $context) ?? throw new RuntimeException(sprintf(
			'Cannot print %s in context %s, content type %s cannot be converted to it.',
			get_debug_type($value),
			strtoupper($context),
			strtoupper($type),
		));
		return $convertor((string) $value);
	}


	/**
	 * Converts an HTML object into the context like included HTML, or returns null where the escaper prints it.
	 */
	private static function convertHtml(HtmlStringable|Nette\HtmlStringable $value, string $context): ?string
	{
		$own = $value instanceof HtmlStringable;
		$type = str_starts_with($context, 'xml')
			? ContentType::Xml // an HTML object is XML there, which {capture} in XML relies on
			: ContentType::Html;
		return match (true) {
			$context === ContentType::Text, // a text template keeps the markup
			!$own && ($type === ContentType::Xml || $context === 'html/attr') => null, // Nette\HtmlStringable is a plain string there
			$type === $context => $value->__toString(),
			default => ($convertor = Latte\Compiler\Escaper::getConvertor($type, $context))
				? $convertor($value->__toString())
				: null,
		};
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
