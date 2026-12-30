<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Runtime;

use Latte;
use Latte\ContentType;
use function in_array, is_string, strlen;
use const ENT_HTML5, ENT_QUOTES;


/**
 * Runtime utilities for handling HTML.
 * @internal
 */
final class HtmlHelpers
{
	/** elements with content other than HTML => elements in them that lead back to it (<annotation-xml> does only with an attribute) */
	public const ForeignElements = [
		'svg' => ['foreignobject', 'desc', 'title'],
		'math' => ['mi', 'mo', 'mn', 'ms', 'mtext'],
		'mglyph' => [],
		'malignmark' => [],
	];


	/**
	 * Checks if the given tag name represents a void (empty) HTML element.
	 */
	public static function isVoidElement(string $name): bool
	{
		static $names = [
			'img' => 1, 'hr' => 1, 'br' => 1, 'input' => 1, 'meta' => 1,
			'area' => 1, 'embed' => 1, 'keygen' => 1, 'source' => 1, 'base' => 1,
			'col' => 1, 'link' => 1, 'param' => 1, 'basefont' => 1, 'frame' => 1, 'isindex' => 1, 'wbr' => 1, 'command' => 1, 'track' => 1,
		];
		return isset($names[strtolower($name)]);
	}


	/**
	 * Determines if the given HTML attribute is a URL attribute that requires special handling.
	 */
	public static function isUrlAttribute(string $tag, string $attr): bool
	{
		$attr = strtolower($attr);
		return in_array($attr, ['href', 'src', 'action', 'formaction', 'xlink:href'], true)
			|| ($attr === 'data' && strtolower($tag) === 'object');
	}


	/**
	 * Returns an empty string instead of a value of a URL attribute that has an unsafe scheme.
	 */
	public static function sanitizeUrlAttr(string $s): string
	{
		$url = trim(self::decodeAttr($s), "\x00..\x20"); // as browsers do
		return Latte\Essential\Filters::checkUrl($url) === '' ? '' : $s;
	}


	/**
	 * Does the text contain a character that cannot be a part of the scheme of a URL?
	 */
	public static function endsUrlScheme(string $html): bool
	{
		return (bool) preg_match('~[^a-z0-9+.\x00-\x20-]~i', self::decodeAttr($html)); // browsers skip control characters
	}


	/**
	 * Decodes entities in the value of an attribute. Browsers accept numeric ones without a semicolon too.
	 */
	private static function decodeAttr(string $s): string
	{
		$s = preg_replace('~&#(?:x[0-9a-f]++|[0-9]++)(?!;)~i', '$0;', $s);
		$s = preg_replace('~&#(?:x0*+1?[0-9a-f]|0*+(?:[12]?[0-9]|3[01]));~i', "\t", $s); // control characters, PHP leaves them encoded
		return html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}


	/**
	 * Classifies script content type based on the MIME type. Whatever is not plainly a data block
	 * counts as JavaScript, because escaping a data block as JS is harmless, while the opposite is not.
	 */
	public static function classifyScriptType(string $type): string
	{
		$type = trim($type, " \t\n\f\r"); // browsers strip ASCII whitespace before matching
		if (preg_match('#text/((x-)?template|html)$#Ai', $type)) {
			return ContentType::Html;

		} elseif (
			preg_match('#[a-z0-9.+-]+/[a-z0-9.+-]+$#Ai', $type)
			&& !preg_match('#.*(script|json)|text/plain$#Ai', $type)
		) {
			return ContentType::Text;
		}

		return ContentType::JavaScript;
	}


	/**
	 * Sanitizes the whole content of <script> that is not JavaScript, so that only its own end tag can end it.
	 */
	public static function sanitizeDataBlock(string $s): string
	{
		$s = preg_replace('#</(?=script|(*F))#i', '<\/', $s); // (*F) prevents quadratic time without JIT
		$res = '';
		$offset = 0;
		while (($start = strpos($s, '<!--', $offset)) !== false) { // <script> inside a comment makes the browser ignore the next </script>
			$end = strpos($s, '-->', $start + 4);
			$end = $end === false ? strlen($s) : $end + 3;
			$res .= substr($s, $offset, $start - $offset)
				. preg_replace('#<(?=script|(*F))#i', '<\\', substr($s, $start, $end - $start));
			$offset = $end;
		}

		return $res . substr($s, $offset);
	}


	/**
	 * Sanitizes the whole content of an element that the browser reads as text, so that only its own end tag can end it.
	 */
	public static function sanitizeTextContent(string $s, string $name): string
	{
		return preg_replace_callback(
			'#<(?=/(\w++))#',
			fn($m) => strcasecmp($m[1], $name) === 0 ? '&lt;' : '<',
			$s,
		);
	}


	/**
	 * Checks if the browser reads the content of the element as text and looks only for its end tag. It does so
	 * in <noscript> when JavaScript is enabled. Content of <script> and <style> has escaping of its own.
	 */
	public static function isTextElement(string $name): bool
	{
		return in_array(strtolower($name), ['textarea', 'title', 'noscript', 'iframe', 'xmp', 'noembed', 'noframes'], true);
	}


	/**
	 * Checks that the HTML tag name can be changed.
	 */
	public static function validateTagChange(mixed $name, ?string $origName = null): string
	{
		$name ??= $origName;
		$origName ??= 'div'; // non-void is default
		if (!is_string($name)) {
			throw new Latte\RuntimeException('Tag name must be string, ' . get_debug_type($name) . ' given');

		} elseif (!preg_match('~' . Latte\Compiler\TemplateLexer::ReTagName . '$~DAu', $name)) {
			throw new Latte\RuntimeException("Invalid tag name '$name'");

		} elseif (self::isVoidElement($name) !== self::isVoidElement($origName)
			|| (strcasecmp($name, $origName) !== 0 && (self::isBoundToName($name) || self::isBoundToName($origName)))
		) {
			throw new Latte\RuntimeException("Forbidden: Cannot change element to <$name>");
		}
		return $name;
	}


	/**
	 * Does Latte escape the attributes or the content of the element according to its name written in the template?
	 */
	private static function isBoundToName(string $name): bool
	{
		$name = strtolower($name);
		return self::isTextElement($name)
			|| in_array($name, ['script', 'style', 'object'], true) // attribute data of <object> is a URL
			|| isset(self::ForeignElements[$name])
			|| in_array($name, array_merge(...array_values(self::ForeignElements)), true);
	}
}
