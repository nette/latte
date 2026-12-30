<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential;

use Latte;
use Latte\ContentType;
use Latte\Runtime\{FilterInfo, Html};
use Stringable;
use function array_key_exists, count, extension_loaded, func_num_args, is_array, is_int, is_string, strlen;
use const ENT_NOQUOTES, ENT_SUBSTITUTE;


/**
 * Template filters. Uses UTF-8 only.
 * @internal
 */
final class Filters
{
	public ?string $locale = null;

	/** @var array<string, \NumberFormatter> */
	private array $numberFormatters = [];


	/**
	 * Converts HTML to plain text.
	 */
	public static function stripHtml(FilterInfo $info, string|Stringable|null $s): string
	{
		$info->validate([null, 'html', 'html/attr', 'html/attr/url', 'html/attr/html', 'html/rcdata', 'xml', 'xml/attr'], __FUNCTION__);
		$s = $info->contentType === 'html/attr/html'
			? Latte\Runtime\HtmlHelpers::convertHtmlAttrToHtml((string) $s)
			: (string) $s;
		$info->contentType = ContentType::Text;
		return Latte\Runtime\HtmlHelpers::convertHtmlToText($s);
	}


	/**
	 * Removes tags from HTML (but remains HTML entities).
	 */
	public static function stripTags(FilterInfo $info, string|Stringable|null $s): string
	{
		$info->contentType ??= ContentType::Html;
		$info->validate(['html', 'html/attr', 'html/attr/url', 'html/attr/html', 'html/rcdata', 'xml', 'xml/attr'], __FUNCTION__);
		return $info->contentType === 'html/attr/html'
			? Latte\Runtime\HtmlHelpers::escapeAttr(strip_tags(Latte\Runtime\HtmlHelpers::convertHtmlAttrToHtml((string) $s)))
			: strip_tags((string) $s);
	}


	/**
	 * Minifies whitespace: collapses runs to a single space, removes it around whitespace-insensitive tags entirely.
	 */
	public static function spaceless(FilterInfo $info, string $s): string
	{
		return (new WhitespaceMinifier($info->contentType ?? ContentType::Text))->minify($s);
	}


	/**
	 * Indents plain text or HTML the content from the left.
	 */
	public static function indent(FilterInfo $info, string $s, int $level = 1, string $chars = "\t"): string
	{
		$indent = str_repeat(addcslashes($chars, '$\\'), max(0, $level));
		if ($level < 1) {
			// do nothing
		} elseif (in_array($info->contentType, [ContentType::Html, ContentType::Xml], true)) {
			$s = self::hidePreformatted($s);
			// (*SKIP) prevents quadratic time on a long run of newlines at the end
			$s = preg_replace('#(?:^|[\r\n]++(*SKIP))(?=[^\r\n])#', '$0' . $indent, $s);
			$s = strtr($s, "\x1F\x1E\x1D\x1A", " \t\r\n");
		} else {
			$s = preg_replace('#(?:^|[\r\n]++(*SKIP))(?=[^\r\n])#', '$0' . $indent, $s);
		}

		return $s;
	}


	/**
	 * Replaces whitespace inside <textarea> and <pre> with control characters.
	 */
	private static function hidePreformatted(string $s): string
	{
		$parts = preg_split('#(</?(?:textarea|pre))#i', $s, flags: PREG_SPLIT_DELIM_CAPTURE); // tags have odd keys
		$last = array_flip(array_map('strtolower', $parts));
		$end = null;
		foreach ($parts as $i => &$part) {
			if ($i % 2 === 0) {
				$part = $end ? strtr($part, " \t\r\n", "\x1F\x1E\x1D\x1A") : $part;
			} elseif ($end) {
				$end = strtolower($part) === $end ? null : $end;
			} else {
				$tag = '</' . strtolower(substr($part, 1));
				$end = ($last[$tag] ?? 0) > $i ? $tag : null; // an element without the end tag is ignored
			}
		}

		return implode('', $parts);
	}


	/**
	 * Join iterable of text or HTML elements with a string.
	 * @param  iterable<string>  $arr
	 */
	public static function implode(iterable $arr, string $glue = ''): string
	{
		return implode($glue, iterator_to_array($arr, preserve_keys: false));
	}


	/**
	 * Join iterable elements with a comma and space.
	 * @param  iterable<string>  $arr
	 */
	public static function commas(iterable $arr, ?string $lastGlue = null): string
	{
		$arr = iterator_to_array($arr, preserve_keys: false);
		if ($lastGlue === null || count($arr) < 2) {
			return implode(', ', $arr);
		}

		$last = array_pop($arr);
		return implode(', ', $arr) . $lastGlue . $last;
	}


	/**
	 * Splits a string by a string.
	 * @return list<string>
	 */
	public static function explode(string $value, string $separator = ''): array
	{
		if ($separator !== '') {
			return explode($separator, $value);
		}

		$parts = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
		if (preg_last_error()) { // e.g. malformed UTF-8
			throw new Latte\RuntimeException(preg_last_error_msg());
		}

		return $parts;
	}


	/**
	 * Repeats text.
	 */
	public static function repeat(FilterInfo $info, string|Stringable|null $s, int $count): string
	{
		return str_repeat((string) $s, $count);
	}


	/**
	 * Date/time formatting.
	 */
	public static function date(
		string|int|\DateTimeInterface|\DateInterval|null $time,
		string $format = "j.\u{a0}n.\u{a0}Y",
	): ?string
	{
		if ($time == null) { // intentionally ==
			return null;
		} elseif ($time instanceof \DateInterval) {
			if (func_num_args() < 2) {
				throw new Latte\RuntimeException("Filter |date: DateInterval requires an explicit format with %-placeholders like |date:'%d days'.");
			}
			return $time->format($format);
		} elseif (is_numeric($time)) {
			$time = (new \DateTime)->setTimestamp((int) $time);
		} elseif (!$time instanceof \DateTimeInterface) {
			$time = new \DateTime($time);
		}

		return $time->format($format);
	}


	/**
	 * Date/time formatting according to locale.
	 */
	public function localDate(
		string|int|\DateTimeInterface|null $value,
		?string $format = null,
		?string $date = null,
		?string $time = null,
	): ?string
	{
		if ($this->locale === null) {
			throw new Latte\RuntimeException('Filter |localDate requires the locale to be set using Engine::setLocale()');
		} elseif ($value == null) { // intentionally ==
			return null;
		} elseif (is_numeric($value)) {
			$value = (new \DateTime)->setTimestamp((int) $value);
		} elseif (!$value instanceof \DateTimeInterface) {
			$value = new \DateTime($value);
			$errors = \DateTime::getLastErrors();
			if (!empty($errors['warnings'])) {
				throw new \InvalidArgumentException(reset($errors['warnings']));
			}
		}

		if ($format === null) {
			$xlt = ['' => \IntlDateFormatter::NONE, 'full' => \IntlDateFormatter::FULL, 'long' => \IntlDateFormatter::LONG,
				'medium' => \IntlDateFormatter::MEDIUM, 'short' => \IntlDateFormatter::SHORT,
				'relative-full' => \IntlDateFormatter::RELATIVE_FULL, 'relative-long' => \IntlDateFormatter::RELATIVE_LONG,
				'relative-medium' => \IntlDateFormatter::RELATIVE_MEDIUM, 'relative-short' => \IntlDateFormatter::RELATIVE_SHORT];
			$time ??= '';
			$date ??= $time === '' ? 'long' : '';
			$formatter = new \IntlDateFormatter($this->locale, $xlt[$date], $xlt[$time]);
		} else {
			$formatter = new \IntlDateFormatter(
				$this->locale,
				pattern: (new \IntlDatePatternGenerator($this->locale))->getBestPattern($format),
			);
		}

		$res = $formatter->format($value);
		$res = preg_replace('~(\d\.) ~', "\$1\u{a0}", $res);
		return $res;
	}


	/**
	 * Formats a number with grouped thousands and optionally decimal digits according to locale.
	 */
	public function number(
		float $number,
		string|int $patternOrDecimals = 0,
		string $decimalSeparator = '.',
		string $thousandsSeparator = ',',
	): string
	{
		if (is_int($patternOrDecimals) && $patternOrDecimals < 0) {
			throw new Latte\RuntimeException('Filter |number: the number of decimal must not be negative');
		} elseif ($this->locale === null || func_num_args() > 2) {
			if (is_string($patternOrDecimals)) {
				throw new Latte\RuntimeException('Filter |number: using a pattern requires setting a locale via Engine::setLocale().');
			}
			return number_format($number, $patternOrDecimals, $decimalSeparator, $thousandsSeparator);
		}

		return $this->getNumberFormatter($this->locale, $patternOrDecimals)->format($number);
	}


	/**
	 * Converts to human-readable file size.
	 */
	public function bytes(float $bytes, int $precision = 2): string
	{
		$bytes = round($bytes);
		$units = ['B', 'kB', 'MB', 'GB', 'TB', 'PB'];
		foreach ($units as $unit) {
			if (abs($bytes) < 1024 || $unit === end($units)) {
				break;
			}

			$bytes /= 1024;
		}

		if ($this->locale === null) {
			$bytes = (string) round($bytes, $precision);
		} else {
			$bytes = $this->getNumberFormatter($this->locale, $precision, \NumberFormatter::MAX_FRACTION_DIGITS)->format($bytes);
		}

		return $bytes . ' ' . $unit;
	}


	/**
	 * Returns a formatter that rounds half up like round() and number_format().
	 */
	private function getNumberFormatter(
		string $locale,
		string|int $patternOrDigits,
		int $digitsAttribute = \NumberFormatter::FRACTION_DIGITS,
	): \NumberFormatter
	{
		$key = $locale . (is_string($patternOrDigits) ? " p$patternOrDigits" : " $digitsAttribute:$patternOrDigits");
		if (!isset($this->numberFormatters[$key])) {
			$formatter = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
			$formatter->setAttribute(\NumberFormatter::ROUNDING_MODE, \NumberFormatter::ROUND_HALFUP);
			if (is_string($patternOrDigits)) {
				$formatter->setPattern($patternOrDigits);
			} else {
				$formatter->setAttribute($digitsAttribute, $patternOrDigits);
			}
			$this->numberFormatters[$key] = $formatter;
		}
		return $this->numberFormatters[$key];
	}


	/**
	 * Performs a search and replace.
	 * @param  string|array<string, string>|array<string>  $search
	 * @param  string|array<string>|null  $replace
	 */
	public static function replace(
		FilterInfo $info,
		string $subject,
		string|array $search,
		string|array|null $replace = null,
	): string
	{
		if (is_array($search)) {
			if (is_array($replace)) {
				return strtr($subject, array_combine($search, $replace));
			} elseif ($replace === null && is_string(key($search))) {
				return strtr($subject, $search);
			} else {
				return strtr($subject, array_fill_keys($search, $replace));
			}
		}

		return str_replace($search, $replace ?? '', $subject);
	}


	/**
	 * Perform a regular expression search and replace.
	 */
	public static function replaceRe(string $subject, string $pattern, string $replacement = ''): string
	{
		$res = preg_replace($pattern, $replacement, $subject);
		if (preg_last_error() || $res === null) {
			throw new Latte\RuntimeException(preg_last_error_msg());
		}

		return $res;
	}


	/**
	 * The data: URI generator.
	 */
	public static function dataStream(string $data, ?string $type = null): string
	{
		if ($type === null) {
			$finfo = finfo_open(FILEINFO_MIME_TYPE);
			if ($finfo) {
				$type = finfo_buffer($finfo, $data) ?: null;
			}
		}
		return 'data:' . ($type ? "$type;" : '') . 'base64,' . base64_encode($data);
	}


	/**
	 * Converts newlines to HTML <br> tags.
	 */
	public static function breaklines(string|Stringable|null $s): Html
	{
		$s = htmlspecialchars((string) $s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
		return new Html(nl2br($s, use_xhtml: false));
	}


	/**
	 * Returns a part of string.
	 */
	public static function substring(string|Stringable|null $s, int $start, ?int $length = null): string
	{
		$s = (string) $s;
		return match (true) {
			extension_loaded('mbstring') => mb_substr($s, $start, $length, 'UTF-8'),
			extension_loaded('iconv') => (string) iconv_substr($s, $start, $length, 'UTF-8'),
			default => throw new Latte\RuntimeException("Filter |substr requires 'mbstring' or 'iconv' extension."),
		};
	}


	/**
	 * Truncates string to maximal length.
	 */
	public static function truncate(string|Stringable|null $s, int $length, string $append = "\u{2026}"): string
	{
		$s = (string) $s;
		if (self::strLength($s) > $length) {
			$length -= self::strLength($append);
			if ($length < 1) {
				return $append;

			} elseif (preg_match('#^.{1,' . $length . '}(?=[\s\x00-/:-@\[-`{-~])#us', $s, $matches)) {
				return $matches[0] . $append;

			} else {
				return self::substring($s, 0, $length) . $append;
			}
		}

		return $s;
	}


	/**
	 * Convert to lower case.
	 */
	public static function lower(string|Stringable|null $s): string
	{
		return mb_strtolower((string) $s, 'UTF-8');
	}


	/**
	 * Convert to upper case.
	 */
	public static function upper(string|Stringable|null $s): string
	{
		return mb_strtoupper((string) $s, 'UTF-8');
	}


	/**
	 * Convert first character to lower case.
	 */
	public static function firstLower(string|Stringable|null $s): string
	{
		$s = (string) $s;
		return self::lower(self::substring($s, 0, 1)) . self::substring($s, 1);
	}


	/**
	 * Convert first character to upper case.
	 */
	public static function firstUpper(string|Stringable|null $s): string
	{
		$s = (string) $s;
		return self::upper(self::substring($s, 0, 1)) . self::substring($s, 1);
	}


	/**
	 * Capitalize string.
	 */
	public static function capitalize(string|Stringable|null $s): string
	{
		return mb_convert_case((string) $s, MB_CASE_TITLE, 'UTF-8');
	}


	/**
	 * Returns length of string or iterable.
	 * @param  array<mixed>|\Countable|\Traversable<mixed>|string  $val
	 */
	public static function length(array|\Countable|\Traversable|string $val): int
	{
		if (is_countable($val)) {
			return count($val);
		} elseif ($val instanceof \Traversable) {
			return iterator_count($val);
		} else {
			return self::strLength($val);
		}
	}


	private static function strLength(string $s): int
	{
		return match (true) {
			extension_loaded('mbstring') => mb_strlen($s, 'UTF-8'),
			extension_loaded('iconv') => (int) iconv_strlen($s, 'UTF-8'),
			default => strlen(@utf8_decode($s)), // @ utf8_decode() is deprecated
		};
	}


	/**
	 * Strips whitespace.
	 */
	public static function trim(FilterInfo $info, string $s, string $charlist = " \t\n\r\0\x0B\u{A0}"): string
	{
		$charlist = preg_quote($charlist, '#');
		// (*SKIP) prevents quadratic time on a long run of the characters inside the string
		$s = preg_replace('#^[' . $charlist . ']+|[' . $charlist . ']++(*SKIP)$#Du', '', $s);
		if (preg_last_error() || $s === null) {
			throw new Latte\RuntimeException(preg_last_error_msg());
		}

		return $s;
	}


	/**
	 * Pad a string to a certain length with another string.
	 */
	public static function padLeft(string|Stringable|int|float|null $s, int $length, string $append = ' '): string
	{
		if ($append === '') {
			throw new \InvalidArgumentException('Filter |padLeft: pad string cannot be empty.');
		}

		$s = (string) $s;
		$length = max(0, $length - self::strLength($s));
		$l = self::strLength($append);
		return str_repeat($append, (int) ($length / $l)) . self::substring($append, 0, $length % $l) . $s;
	}


	/**
	 * Pad a string to a certain length with another string.
	 */
	public static function padRight(string|Stringable|int|float|null $s, int $length, string $append = ' '): string
	{
		if ($append === '') {
			throw new \InvalidArgumentException('Filter |padRight: pad string cannot be empty.');
		}

		$s = (string) $s;
		$length = max(0, $length - self::strLength($s));
		$l = self::strLength($append);
		return $s . str_repeat($append, (int) ($length / $l)) . self::substring($append, 0, $length % $l);
	}


	/**
	 * Reverses string or array.
	 * @template K
	 * @template V
	 * @param  iterable<K, V>|string  $val
	 * @return ($val is string ? string : array<K, V>)
	 */
	public static function reverse(string|iterable $val, bool $preserveKeys = false): string|array
	{
		return is_string($val)
			? (string) iconv('UTF-32LE', 'UTF-8', strrev((string) iconv('UTF-8', 'UTF-32BE', $val)))
			: array_reverse(iterator_to_array($val, preserve_keys: $preserveKeys), $preserveKeys);
	}


	/**
	 * Returns the values from a single column in the input array.
	 * @param  iterable<mixed>  $data
	 * @return mixed[]
	 */
	public static function column(iterable $data, string|int|null $columnKey, string|int|null $indexKey = null): array
	{
		return array_column(iterator_to_array($data, preserve_keys: false), $columnKey, $indexKey);
	}


	/**
	 * Chunks items by returning an array of arrays with the given number of items.
	 * @param  iterable<mixed>  $list
	 * @return \Generator<int, array<mixed>>
	 */
	public static function batch(iterable $list, int $length, mixed $rest = null): \Generator
	{
		$batch = [];
		foreach ($list as $key => $value) {
			if (array_key_exists($key, $batch)) { // an iterator may repeat keys
				$batch[] = $value;
			} else {
				$batch[$key] = $value;
			}
			if (count($batch) >= $length) {
				yield $batch;
				$batch = [];
			}
		}

		if ($batch) {
			if ($rest !== null) {
				while (count($batch) < $length) {
					$batch[] = $rest;
				}
			}

			yield $batch;
		}
	}


	/**
	 * Sorts elements using the comparison function and preserves the key association.
	 * @template K
	 * @template V
	 * @param  iterable<K, V>  $data
	 * @param  ?(\Closure(mixed, mixed): int)  $comparison
	 * @param  string|int|(\Closure(V): mixed)|null  $by
	 * @param  string|int|(\Closure(K): mixed)|bool  $byKey
	 * @return iterable<K, V>
	 */
	public function sort(
		iterable $data,
		?\Closure $comparison = null,
		string|int|\Closure|null $by = null,
		string|int|\Closure|bool $byKey = false,
	): iterable
	{
		if ($byKey !== false) {
			if ($by !== null) {
				throw new \InvalidArgumentException('Filter |sort cannot use both $by and $byKey.');
			}
			$by = $byKey === true ? null : $byKey;
		}

		if ($comparison) {
		} elseif ($this->locale === null) {
			$comparison = fn($a, $b) => $a <=> $b;
		} else {
			$collator = new \Collator($this->locale);
			$comparison = fn($a, $b) => is_string($a) && is_string($b)
				? $collator->compare($a, $b)
				: $a <=> $b;
		}

		$comparison = match (true) {
			$by === null => $comparison,
			$by instanceof \Closure => fn($a, $b) => $comparison($by($a), $by($b)),
			default => fn($a, $b) => $comparison(is_array($a) ? $a[$by] : $a->$by, is_array($b) ? $b[$by] : $b->$by),
		};

		if (is_array($data)) {
			$byKey ? uksort($data, $comparison) : uasort($data, $comparison);
			return $data;
		}

		$pairs = [];
		foreach ($data as $key => $value) {
			$pairs[] = [$key, $value];
		}
		uasort($pairs, fn($a, $b) => $byKey ? $comparison($a[0], $b[0]) : $comparison($a[1], $b[1]));

		return new AuxiliaryIterator($pairs);
	}


	/**
	 * Groups elements by the element indices and preserves the key association and order.
	 * @template K
	 * @template V
	 * @param  iterable<K, V>  $data
	 * @param  string|int|(\Closure(V, K): mixed)  $by
	 * @return iterable<iterable<K, V>>
	 */
	public static function group(iterable $data, string|int|\Closure $by): iterable
	{
		$fn = $by instanceof \Closure ? $by : fn($a) => is_array($a) ? $a[$by] : $a->$by;
		$keys = $groups = [];
		$index = 0;
		$prevKey = null;

		foreach ($data as $k => $v) {
			$groupKey = $fn($v, $k);
			if (!$groups || $prevKey !== $groupKey) {
				$index = array_search($groupKey, $keys, strict: true);
				if ($index === false) {
					$index = count($keys);
					$keys[$index] = $groupKey;
				}
				$prevKey = $groupKey;
			}
			$groups[$index][] = [$k, $v];
		}

		return new AuxiliaryIterator(array_map(
			fn($key, $group) => [$key, new AuxiliaryIterator($group)],
			$keys,
			$groups,
		));
	}


	/**
	 * Filters elements according to a given $predicate. Maintains original keys.
	 * @template K
	 * @template V
	 * @param  iterable<K, V>  $iterable
	 * @param  callable(V, K, iterable<K, V>): bool  $predicate
	 * @return iterable<K, V>
	 */
	public static function filter(iterable $iterable, callable $predicate): iterable
	{
		foreach ($iterable as $k => $v) {
			if ($predicate($v, $k, $iterable)) {
				yield $k => $v;
			}
		}
	}


	/**
	 * Transforms elements using the given $transformer. Maintains original keys.
	 * @template K
	 * @template V
	 * @template R
	 * @param  iterable<K, V>  $iterable
	 * @param  callable(V, K, iterable<K, V>): R  $transformer
	 * @return iterable<K, R>
	 */
	public static function map(iterable $iterable, callable $transformer): iterable
	{
		foreach ($iterable as $k => $v) {
			yield $k => $transformer($v, $k, $iterable);
		}
	}


	/**
	 * Returns value clamped to the inclusive range of min and max.
	 */
	public static function clamp(int|float $value, int|float $min, int|float $max): int|float
	{
		if ($min > $max) {
			throw new \InvalidArgumentException("Minimum ($min) is not less than maximum ($max).");
		}

		return min(max($value, $min), $max);
	}


	/**
	 * Generates URL-encoded query string
	 * @param  string|array<mixed>  $data
	 */
	public static function query(string|array $data): string
	{
		return is_array($data)
			? http_build_query($data, '', '&')
			: urlencode($data);
	}


	/**
	 * Is divisible by?
	 */
	public static function divisibleBy(int $value, int $by): bool
	{
		if ($by === 0) {
			throw new \InvalidArgumentException('Cannot check divisibility by zero.');
		}

		return $value % $by === 0;
	}


	/**
	 * Is odd?
	 */
	public static function odd(int $value): bool
	{
		return $value % 2 !== 0;
	}


	/**
	 * Is even?
	 */
	public static function even(int $value): bool
	{
		return $value % 2 === 0;
	}


	/**
	 * Returns the first element in an array or character in a string, or null if none.
	 * @param  string|iterable<mixed>  $value
	 * @return ($value is string ? string : mixed)
	 */
	public static function first(string|iterable $value): mixed
	{
		if (is_string($value)) {
			return self::substring($value, 0, 1);
		}

		foreach ($value as $item) {
			return $item;
		}

		return null;
	}


	/**
	 * Returns the last element in an iterable or character in a string, or null if none.
	 * @param  string|iterable<mixed>  $value
	 * @return ($value is string ? string : mixed)
	 */
	public static function last(string|iterable $value): mixed
	{
		if (is_string($value)) {
			return self::substring($value, -1);
		}

		$value = iterator_to_array($value, preserve_keys: false);
		return $value ? $value[array_key_last($value)] : null;
	}


	/**
	 * Extracts a slice of an array, string or iterator.
	 * @param  string|iterable<mixed>  $value
	 * @return ($value is string ? string : ($value is array ? array<mixed> : \Generator))
	 */
	public static function slice(
		string|iterable $value,
		int $start,
		?int $length = null,
		bool $preserveKeys = false,
	): string|array|\Generator
	{
		if (is_string($value)) {
			return self::substring($value, $start, $length);
		} elseif (is_array($value)) {
			return array_slice($value, $start, $length, $preserveKeys);
		}

		return (function () use ($value, $start, $length, $preserveKeys) {
			$i = 0;
			$count = 0;
			if ($start < 0 || $length < 0) { // counting from the end requires reading the whole iterator
				$pairs = [];
				foreach ($value as $key => $val) {
					$pairs[] = [$key, $val];
				}
				foreach (array_slice($pairs, $start, $length) as [$key, $val]) {
					yield ($preserveKeys ? $key : $count++) => $val;
				}
				return;
			}

			foreach ($value as $key => $val) {
				if ($i++ < $start) {
					continue;
				}
				if ($length !== null && $count >= $length) {
					break;
				}
				yield ($preserveKeys ? $key : $count) => $val;
				$count++;
			}
		})();
	}


	/**
	 * Rounds number to specified precision.
	 */
	public static function round(float $value, int $precision = 0): float
	{
		return round($value, $precision);
	}


	/**
	 * Rounds number down to specified precision.
	 */
	public static function floor(float $value, int $precision = 0): float
	{
		return floor($value * 10 ** $precision) / 10 ** $precision;
	}


	/**
	 * Rounds number up to specified precision.
	 */
	public static function ceil(float $value, int $precision = 0): float
	{
		return ceil($value * 10 ** $precision) / 10 ** $precision;
	}


	/**
	 * Picks random element/char.
	 * @param  string|iterable<mixed>  $values
	 * @return ($values is string ? string : mixed)
	 */
	public static function random(string|iterable $values): mixed
	{
		$values = is_string($values)
			? self::explode($values)
			: iterator_to_array($values, preserve_keys: false);

		return $values
			? $values[array_rand($values)]
			: null;
	}


	/**
	 * Sanitizes string for use inside href attribute.
	 */
	public static function checkUrl(mixed $s): mixed
	{
		if (!is_string($s) && !$s instanceof Stringable) {
			return $s;
		}

		$s = $s instanceof Latte\Runtime\HtmlStringable
			? Latte\Runtime\HtmlHelpers::convertHtmlToText((string) $s)
			: (string) $s;

		return preg_match('~^(?:(?:https?|ftp):(?:|//|//[^@]+(?:/.*)?)|(?:mailto|tel|sms):.*|[^:/?#]*[/?#].*|[^:]+)$~Di', $s) ? $s : '';
	}
}
