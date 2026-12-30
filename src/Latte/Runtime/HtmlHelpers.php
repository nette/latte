<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Runtime;

use Latte;
use Latte\ContentType;
use Nette;
use function count, in_array, is_array, is_bool, is_float, is_int, is_string, strlen;
use const ENT_HTML5, ENT_NOQUOTES, ENT_QUOTES, ENT_SUBSTITUTE, JSON_INVALID_UTF8_SUBSTITUTE, JSON_THROW_ON_ERROR, JSON_UNESCAPED_SLASHES, JSON_UNESCAPED_UNICODE;


/**
 * Runtime utilities for handling HTML.
 * @internal
 */
final class HtmlHelpers
{
	/** built-in content types of attributes: lowercase name or prefix with trailing * => ContentType::JavaScript, Css or Html */
	public const AttributeContentTypes = [
		'on*' => ContentType::JavaScript,
		'style' => ContentType::Css,
		'srcdoc' => ContentType::Html,
	];

	/** elements with content other than HTML => elements in them that lead back to it (<annotation-xml> does only with an attribute) */
	public const ForeignElements = [
		'svg' => ['foreignobject', 'desc', 'title'],
		'math' => ['mi', 'mo', 'mn', 'ms', 'mtext'],
		'mglyph' => [],
		'malignmark' => [],
	];

	private const BooleanAttributes = [
		'allowfullscreen' => 1, 'async' => 1, 'autofocus' => 1, 'autoplay' => 1, 'checked' => 1, 'controls' => 1,
		'default' => 1, 'defer' => 1, 'disabled' => 1, 'formnovalidate' => 1, 'inert' => 1, 'ismap' => 1,
		'itemscope' => 1, 'loop' => 1, 'multiple' => 1, 'muted' => 1, 'nomodule' => 1, 'novalidate' => 1,
		'open' => 1, 'playsinline' => 1, 'readonly' => 1, 'required' => 1, 'reversed' => 1, 'selected' => 1,
	];

	/** enumerated attributes whose keywords are 'true' and 'false' */
	private const TristateAttributes = [
		'contenteditable' => 1, 'draggable' => 1, 'spellcheck' => 1, 'writingsuggestions' => 1,
	];

	/** boolean-like attributes accepting an optional keyword, e.g. hidden="until-found" */
	private const ValuedBooleanAttributes = [
		'hidden' => 1, 'popover' => 1,
	];

	private const SpaceSeparatedAttributes = [
		'accesskey' => 1, 'class' => 1, 'headers' => 1, 'itemprop' => 1, 'ping' => 1, 'rel' => 1, 'role' => 1, 'sandbox' => 1,
	];

	/** named character references that browsers decode even without a semicolon */
	private const LegacyEntities = '(?:[aeiou](?:acute|circ|grave|uml)|[ano]tilde|y(?:acute|uml)|aring|aelig|ccedil|eth|oslash|thorn|szlig'
		. '|amp|lt|gt|quot|nbsp|iexcl|cent|pound|curren|yen|brvbar|sect|uml|copy|ord[fm]|[lr]aquo|not|shy|reg|macr|deg|plusmn'
		. '|sup[123]|acute|micro|para|middot|cedil|frac(?:1[24]|34)|iquest|times|divide)';


	/**
	 * Escapes string for use inside HTML text.
	 */
	public static function escapeText(mixed $s): string
	{
		if ($s instanceof HtmlStringable || $s instanceof Nette\HtmlStringable) {
			return $s->__toString();
		}

		return self::separateBraces(htmlspecialchars((string) $s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'));
	}


	/**
	 * Escapes string for use inside <textarea> and <title>, whose content is kept intact.
	 */
	public static function escapeRcData(mixed $s): string
	{
		return $s instanceof HtmlStringable || $s instanceof Nette\HtmlStringable
			? self::convertHtmlToRcData($s->__toString())
			: htmlspecialchars((string) $s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}


	/**
	 * Escapes string for use inside HTML attribute value.
	 */
	public static function escapeAttr(mixed $s): string
	{
		if ($s instanceof HtmlStringable) {
			$s = self::convertHtmlToText($s->__toString());
		}
		$s = (string) $s;
		$s = htmlspecialchars($s, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
		$s = str_replace('{', '&#123;', $s);
		return $s;
	}


	/**
	 * Escapes HTML for use inside attribute holding an HTML document (srcdoc).
	 */
	public static function escapeHtmlAttr(mixed $s): string
	{
		$document = $s instanceof HtmlStringable || $s instanceof Nette\HtmlStringable
			? $s->__toString()
			: self::escapeAttr($s); // the value can land in the text as well as in an attribute of the document
		return self::escapeAttr($document);
	}


	/**
	 * Escapes string for use as JavaScript string inside HTML attribute value.
	 */
	public static function escapeJsAttr(mixed $s): string
	{
		return self::escapeAttr(Helpers::escapeJs($s));
	}


	/**
	 * Escapes string for use inside HTML tag.
	 */
	public static function escapeTag(mixed $s): string
	{
		$s = (string) $s;
		$s = htmlspecialchars($s, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
		return preg_replace_callback(
			'#[=/\s]#',
			fn($m) => '&#' . ord($m[0]) . ';',
			$s,
		);
	}


	/**
	 * Escapes string for use inside HTML/XML comments.
	 */
	public static function escapeComment(mixed $s): string
	{
		$s = (string) $s;
		if ($s && ($s[0] === '-' || $s[0] === '>' || $s[0] === '!')) {
			$s = ' ' . $s;
		}

		$s = str_replace('--', '- - ', $s);
		if (str_ends_with($s, '-')) {
			$s .= ' ';
		}

		return $s;
	}


	/**
	 * Escapes HTML for usage in <script type=text/html>
	 */
	public static function escapeRawHtml(mixed $s): string
	{
		if ($s instanceof HtmlStringable || $s instanceof Nette\HtmlStringable) {
			return self::convertHtmlToRawText($s->__toString());
		}

		return self::escapeAttr($s); // the value can land in the text as well as in an attribute of the template
	}


	/**
	 * Escapes only quotes.
	 */
	public static function escapeQuotes(mixed $s): string
	{
		return strtr((string) $s, ['"' => '&quot;', "'" => '&apos;']);
	}


	/**
	 * Converts the content of <script> or <style> in <svg> for usage in an HTML one, where entities have no meaning.
	 */
	public static function convertForeignToRawText(string $s): string
	{
		return self::convertJSToRawText(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}


	/**
	 * Escapes the end of a CDATA section, even one that would arise together with the neighbouring text. The content does not change.
	 */
	public static function escapeCdata(mixed $s): string
	{
		return preg_replace('~^(?=]?>)|(?<=]])(?=>)|(?<=])\z~', ']]><![CDATA[', (string) $s);
	}


	/**
	 * Converts the content of <script> or <style> in <svg> for usage in a CDATA section, where entities have no meaning.
	 */
	public static function convertForeignToCdata(string $s): string
	{
		return self::escapeCdata(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}


	/**
	 * Converts the content of a CDATA section for usage in an HTML <script> or <style>.
	 */
	public static function convertCdataToRawText(string $s): string
	{
		return self::convertJSToRawText(str_replace(']]><![CDATA[', '', $s));
	}


	/**
	 * Converts the content of a CDATA section for usage in <script> or <style> in <svg> without it.
	 */
	public static function convertCdataToForeign(string $s): string
	{
		return self::escapeRcData(str_replace(']]><![CDATA[', '', $s));
	}


	/**
	 * Converts JS and CSS for usage in <script> or <style>
	 */
	public static function convertJSToRawText(mixed $s): string
	{
		return preg_replace('#</(script|style|(*F))#i', '<\/$1', (string) $s); // (*F) prevents quadratic time without JIT
	}


	/**
	 * Sanitizes <script> in <script type=text/html>
	 */
	public static function convertHtmlToRawText(string $s): string
	{
		return preg_replace('#(</?)(script|(*F))#i', '$1x-$2', $s); // (*F) prevents quadratic time without JIT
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
	 * Converts HTML text to quoted attribute.
	 */
	public static function convertHtmlToAttr(string $s): string
	{
		return self::escapeAttr(self::convertHtmlToText($s));
	}


	/**
	 * Converts an HTML attribute value back to HTML text with re-encoded special characters.
	 */
	public static function convertAttrToHtml(string $s): string
	{
		return self::escapeText(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}


	/**
	 * Converts an HTML attribute value to an attribute holding an HTML document (srcdoc).
	 */
	public static function convertAttrToHtmlAttr(string $s): string
	{
		return self::escapeHtmlAttr(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}


	/**
	 * Converts an attribute value holding an HTML document (srcdoc) to HTML text.
	 */
	public static function convertHtmlAttrToHtml(string $s): string
	{
		$s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		return self::separateBraces(str_replace('&#123;', '{', $s)); // a brace of an escaped value is still an entity
	}


	/**
	 * Converts HTML to content of <textarea> or <title>.
	 */
	public static function convertHtmlToRcData(string $s): string
	{
		// also a trailing start of the end tag, which the next output could complete
		return preg_replace('#<(?=/(?:textarea|title)|(?:/(?:t(?:e(?:x(?:t(?:a(?:r(?:e)?)?)?)?)?|i(?:t(?:l)?)?)?)?)?\z)#i', '&lt;', $s);
	}


	/**
	 * Converts content of <textarea> or <title> to HTML text.
	 */
	public static function convertRcDataToHtml(string $s): string
	{
		return self::separateBraces($s);
	}


	/**
	 * Converts HTML to plain text.
	 */
	public static function convertHtmlToText(string $s): string
	{
		$s = strip_tags($s);
		return html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}


	/**
	 * Separates braces by an empty comment so that {{ cannot form, not even with the adjacent output.
	 */
	private static function separateBraces(string $s): string
	{
		if (str_contains($s, '{')) {
			$s = preg_replace('~\{(?=\{|$)~D', '{<!-- -->', $s);
			$s = $s[0] === '{' ? '<!-- -->' . $s : $s;
		}
		return $s;
	}


	/**
	 * Returns the content type of an HTML attribute (exact name first, then the longest prefix), or null if there is none.
	 * @param  array<string, string>  $contentTypes  lowercase name or prefix with trailing * => content type, see AttributeContentTypes
	 */
	public static function matchAttributeContentType(string $name, array $contentTypes = self::AttributeContentTypes): ?string
	{
		$name = strtolower($name);
		if (isset($contentTypes[$name])) {
			return $contentTypes[$name];
		}

		$res = null;
		$len = 0;
		foreach ($contentTypes as $key => $contentType) {
			if (str_ends_with($key, '*') && strlen($key) > $len && str_starts_with($name, substr($key, 0, -1))) {
				$res = $contentType;
				$len = strlen($key);
			}
		}
		return $res;
	}


	/**
	 * Returns the type category of an HTML attribute: 'bool', 'tristate', 'valuedBool', 'list', 'data', 'aria', 'style', 'srcdoc', or ''.
	 * @param  array<string, string>  $contentTypes  see matchAttributeContentType()
	 */
	public static function classifyAttributeType(string $name, array $contentTypes = self::AttributeContentTypes): string
	{
		static $cache = [];
		if (isset($cache[$name]) && $cache[$name][0] === $contentTypes) {
			return $cache[$name][1];
		} elseif (count($cache) >= 1000) { // names in n:attr may come from data
			$cache = [];
		}

		$key = $name;
		$name = strtolower($name);
		$contentType = self::matchAttributeContentType($name, $contentTypes);
		$type = match (true) {
			$contentType === ContentType::JavaScript => '',
			$contentType === ContentType::Css => 'style',
			$contentType === ContentType::Html => 'srcdoc',
			$contentType !== null => throw new \LogicException("Unknown content type '$contentType' of attribute '$name'."),
			isset(self::BooleanAttributes[$name]) => 'bool',
			isset(self::TristateAttributes[$name]) => 'tristate',
			isset(self::ValuedBooleanAttributes[$name]) => 'valuedBool',
			isset(self::SpaceSeparatedAttributes[$name]) => 'list',
			str_starts_with($name, 'data-') => 'data',
			str_starts_with($name, 'aria-') => 'aria',
			default => '',
		};
		$cache[$key] = [$contentTypes, $type];
		return $type;
	}


	/**
	 * Formats common HTML attribute.
	 */
	public static function formatAttribute(string $namePart, mixed $value, bool $migrationWarnings = false): string
	{
		if ($migrationWarnings) {
			if ($value === null) {
				self::triggerMigrationWarning(trim($namePart), $value);
			} elseif (is_string($value) && str_starts_with($name = ltrim($namePart), 'on')) {
				self::triggerMigrationWarning($name, 'string value: previously it was JSON-encoded, now it is rendered as a string');
			}
		}
		return match (true) {
			is_string($value), is_int($value), is_float($value), $value instanceof \Stringable => $namePart
				. '="' . self::escapeAttr($value) . '"',
			$value === null => '',
			default => self::triggerInvalidValue(trim($namePart), $value) ?? '',
		};
	}


	/**
	 * Formats boolean HTML attribute.
	 */
	public static function formatBoolAttribute(string $namePart, mixed $value): string
	{
		return $value ? $namePart : '';
	}


	/**
	 * Formats HTML attribute whose keywords are 'true' and 'false'.
	 */
	public static function formatTristateAttribute(string $namePart, mixed $value, bool $migrationWarnings = false): string
	{
		if ($migrationWarnings && is_bool($value)) {
			self::triggerMigrationWarning(trim($namePart), $value);
		}
		return match (true) {
			is_bool($value) => $namePart . '="' . ($value ? 'true' : 'false') . '"',
			default => self::formatAttribute($namePart, $value),
		};
	}


	/**
	 * Formats boolean HTML attribute accepting an optional keyword.
	 */
	public static function formatValuedBoolAttribute(string $namePart, mixed $value): string
	{
		return match (true) {
			!$value => '', // falsy values are not keywords; hidden="0" would map back to the hidden state
			$value === true => $namePart,
			default => self::formatAttribute($namePart, $value),
		};
	}


	/**
	 * Formats space separated HTML attribute.
	 */
	public static function formatListAttribute(string $namePart, mixed $value): string
	{
		return match (true) {
			is_array($value) => self::formatArrayAttribute($namePart, $value, fn($v, $k) => $v === true ? $k : $v, ' '),
			default => self::formatAttribute($namePart, $value),
		};
	}


	/**
	 * Formats HTML attribute 'style'.
	 */
	public static function formatStyleAttribute(string $namePart, mixed $value): string
	{
		return match (true) {
			is_array($value) => self::formatArrayAttribute($namePart, $value, fn($v, $k) => is_string($k) ? $k . ': ' . $v : $v, '; '),
			default => self::formatAttribute($namePart, $value),
		};
	}


	/**
	 * Formats HTML attribute 'srcdoc', whose value is an HTML document.
	 */
	public static function formatSrcdocAttribute(string $namePart, mixed $value, bool $migrationWarnings = false): string
	{
		if (!is_string($value) && !is_int($value) && !is_float($value) && !$value instanceof \Stringable) {
			return self::formatAttribute($namePart, $value, $migrationWarnings);
		}

		if ($migrationWarnings
			&& !$value instanceof HtmlStringable
			&& !$value instanceof Nette\HtmlStringable
			&& (preg_match('~<[a-z/!?]|&(?:#(?:\d|x[\da-f])|' . self::LegacyEntities . ')~i', $s = (string) $value)
				|| html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $s) // the document differs from the text
		) {
			self::triggerMigrationWarning(
				trim($namePart),
				'string value: previously it was rendered as HTML, now it is escaped as text (wrap trusted HTML in Latte\Runtime\Html)',
			);
		}
		return $namePart . '="' . self::escapeHtmlAttr($value) . '"';
	}


	/**
	 * Formats data-* HTML attribute.
	 */
	public static function formatDataAttribute(string $namePart, mixed $value, bool $migrationWarnings = false): string
	{
		if ($migrationWarnings && (is_bool($value) || $value === null)) {
			self::triggerMigrationWarning(trim($namePart), $value);
		}
		return match (true) {
			is_bool($value) => $namePart . '="' . ($value ? 'true' : 'false') . '"',
			is_array($value) || $value instanceof \stdClass => self::formatJsonAttribute($namePart, $value),
			default => self::formatAttribute($namePart, $value),
		};
	}


	/**
	 * Formats HTML attribute with JSON-encoded value.
	 */
	public static function formatJsonAttribute(string $namePart, mixed $value): string
	{
		$json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
		return $namePart . '=' . (str_contains($json, '"')
			? "'" . str_replace(['&', "'"], ['&amp;', '&apos;'], $json) . "'"
			: '"' . str_replace(['&', '"'], ['&amp;', '&quot;'], $json) . '"');
	}


	/**
	 * Formats aria-* HTML attribute.
	 */
	public static function formatAriaAttribute(string $namePart, mixed $value, bool $migrationWarnings = false): string
	{
		return is_array($value)
			? self::formatArrayAttribute($namePart, $value, fn($v, $k) => $v === true ? $k : $v, ' ')
			: self::formatTristateAttribute($namePart, $value, $migrationWarnings);
	}


	/** @param  array<mixed>  $items */
	private static function formatArrayAttribute(string $namePart, array $items, \Closure $cb, string $separator): string
	{
		$res = [];
		foreach ($items as $k => $v) {
			if ($v != null) { // intentionally ==, skip nulls & empty string
				$res[] = $cb($v, $k);
			}
		}
		return $res ? $namePart . '="' . self::escapeAttr(implode($separator, $res)) . '"' : '';
	}


	/**
	 * Triggers an E_USER_WARNING for an invalid attribute value type.
	 */
	public static function triggerInvalidValue(string $name, mixed $value): void
	{
		$source = Latte\Helpers::guessTemplatePosition();
		$type = get_debug_type($value);
		trigger_error("Invalid value for attribute '$name': $type is not allowed" . ($source ? " ($source)" : '.'), E_USER_WARNING);
	}


	/**
	 * Triggers an E_USER_WARNING about a behavior change in attribute rendering.
	 */
	public static function triggerMigrationWarning(string $name, mixed $value): void
	{
		$source = Latte\Helpers::guessTemplatePosition();
		$message = match ($value) {
			null => "value null: previously it rendered as $name=\"\", now the attribute is omitted",
			true => "value true: previously it rendered as $name=\"1\", now it renders as $name=\"true\"",
			false => "value false: previously it rendered as $name=\"\", now it renders as $name=\"false\"",
			default => $value,
		};
		trigger_error("Behavior change for attribute '$name' with $message" . ($source ? " ($source)" : '.'), E_USER_WARNING);
	}


	/**
	 * Checks if the given tag name represents a void (empty) HTML element.
	 */
	public static function isVoidElement(string $name): bool
	{
		static $names = [
			'img' => 1, 'hr' => 1, 'br' => 1, 'input' => 1, 'meta' => 1, 'area' => 1, 'embed' => 1,
			'keygen' => 1, 'source' => 1, 'base' => 1, 'col' => 1, 'link' => 1, 'param' => 1,
			'basefont' => 1, 'frame' => 1, 'isindex' => 1, 'wbr' => 1, 'command' => 1, 'track' => 1,
		];
		return isset($names[strtolower($name)]);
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
	 * Determines if the given HTML attribute is a URL attribute that requires special handling.
	 */
	public static function isUrlAttribute(string $tag, string $attr): bool
	{
		$attr = strtolower($attr);
		return in_array($attr, ['href', 'src', 'action', 'formaction', 'xlink:href'], true)
			|| ($attr === 'data' && strtolower($tag) === 'object');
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


	/**
	 * Validates that the HTML attribute name contains only allowed characters.
	 */
	public static function validateAttributeName(mixed $name): void
	{
		if (!is_string($name)) {
			throw new Latte\RuntimeException('Attribute name must be string, ' . get_debug_type($name) . ' given');

		} elseif (!preg_match('~' . Latte\Compiler\TemplateLexer::ReAttrName . '+$~DAu', $name)) {
			throw new Latte\RuntimeException("Invalid attribute name '$name'");
		}
	}
}
