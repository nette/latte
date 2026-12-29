<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler;

use Latte\{CompileException, Helpers};
use function in_array, is_array, is_resource, strlen;


/**
 * PHP helpers.
 * @internal
 */
final class PhpHelpers
{
	/**
	 * Optimizes code readability.
	 */
	public static function reformatCode(string $source): string
	{
		$res = '';
		$lastChar = ';';
		$tokens = new \ArrayIterator(token_get_all($source));
		$level = 0;

		foreach ($tokens as $n => $token) {
			$next = $tokens[$n + 1] ?? [null, ''];

			if (is_array($token)) {
				[$name, $token] = $token;
				if ($name === T_ELSE || $name === T_ELSEIF) {
					if ($next === ':' && $lastChar === '}') {
						$res .= ';'; // semicolon needed in if(): ... if() ... else:
					}

					$lastChar = '';
					$res .= $token;

				} elseif ($name === T_DOC_COMMENT || $name === T_COMMENT) {
					$res .= preg_replace("#\n[ \t]*+(?!\n)#", "\n" . str_repeat("\t", $level), $token);

				} elseif ($name === T_WHITESPACE) {
					$prev = $tokens[$n - 1];
					$lines = substr_count($token, "\n");
					if ($prev === '}' && in_array($next[0], [T_ELSE, T_ELSEIF, T_CATCH, T_FINALLY], true)) {
						$token = ' ';
					} elseif ($prev === '{' || $prev === '}' || $prev === ';' || $lines) {
						$token = str_repeat("\n", max(1, $lines)) . str_repeat("\t", $level); // indent last line
					} elseif (is_array($prev) && $prev[0] === T_OPEN_TAG) {
						$token = '';
					}

					$res .= $token;

				} elseif ($name === T_OBJECT_OPERATOR) {
					$lastChar = '->';
					$res .= $token;

				} elseif ($name === T_OPEN_TAG) {
					$res .= $next[0] === T_DECLARE ? '<?php ' : "<?php\n";

				} elseif ($name === T_CLOSE_TAG) {
					throw new \LogicException('Unexpected token');

				} else {
					if (in_array($name, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
						$level++;
					}

					$lastChar = '';
					$res .= $token;
				}
			} else {
				if ($token === '{' || $token === '[') {
					$level++;
				} elseif ($token === '}' || $token === ']') {
					$level--;
					$res .= "\x08";

				} elseif ($token === ';') {
					if ($next[0] !== T_WHITESPACE) {
						$token .= "\n" . str_repeat("\t", $level); // indent last line
					}
				}

				$lastChar = $token;
				$res .= $token;
			}
		}

		$res = str_replace(["\t\x08", "\x08"], '', $res);
		return $res;
	}


	/**
	 * Exports value to PHP code representation.
	 */
	public static function dump(mixed $value, bool $multiline = false): string
	{
		if (is_array($value)) {
			$indexed = array_is_list($value);
			$s = '';
			foreach ($value as $k => $v) {
				$s .= $multiline
					? ($s === '' ? "\n" : '') . "\t" . ($indexed ? '' : self::dump($k) . ' => ') . self::dump($v) . ",\n"
					: ($s === '' ? '' : ', ') . ($indexed ? '' : self::dump($k) . ' => ') . self::dump($v);
			}

			return '[' . $s . ']';

		} elseif ($value === null) {
			return 'null';
		} else {
			return var_export($value, return: true);
		}
	}


	/**
	 * Optimizes consecutive echo statements into single call.
	 */
	public static function optimizeEcho(string $source): string
	{
		$res = '';
		$inEcho = false;
		$str = '';
		$length = 0; // of the part of $str from complete statements
		$rest = ''; // code after them
		$prev = ';'; // the last token that is not a space or a comment

		foreach (token_get_all($source) as $token) {
			$code = is_array($token) ? $token[1] : $token;
			if ($token[0] === T_ECHO && in_array($prev, [';', '{', '}', ':'], true)) { // not the body of if () without braces
				$inEcho = true;

			} elseif ($inEcho && $prev === T_ECHO && $token[0] === T_CONSTANT_ENCAPSED_STRING && $code[0] === "'") {
				$str .= strtr(substr($code, 1, -1), ['\\\\' => '\\', "\\'" => "'"]);

			} elseif ($inEcho && $token === ';') {
				if ($str !== '') {
					$length = strlen($str);
					$rest = '';
				}

			} elseif ($inEcho && $token[0] !== T_WHITESPACE) {
				$res .= self::exportEcho(substr($str, 0, $length)) . $rest;
				$inEcho = false;
				$str = $rest = '';
				$length = 0;
			}

			if ($inEcho) {
				$rest .= $code;
			} else {
				$res .= $code;
			}

			if (!in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG], true)) {
				$prev = $token[0];
			}
		}

		return $res . self::exportEcho(substr($str, 0, $length)) . $rest;
	}


	private static function exportEcho(string $str): string
	{
		return match ($str) {
			'' => '',
			"\n" => 'echo "\n"',
			default => 'echo ' . var_export($str, return: true),
		};
	}


	/**
	 * Decodes number string to int or float value.
	 */
	public static function decodeNumber(string $str, ?int &$base = null): int|float|null
	{
		$str = str_replace('_', '', $str);

		if ($str[0] !== '0' || $str === '0') {
			$base = 10;
			return $str + 0;
		} elseif ($str[1] === 'x' || $str[1] === 'X') {
			$base = 16;
			return @hexdec($str); // @ a number above PHP_INT_MAX triggers a notice in PHP 8.6
		} elseif ($str[1] === 'b' || $str[1] === 'B') {
			$base = 2;
			return @bindec($str); // @ a number above PHP_INT_MAX triggers a notice in PHP 8.6
		} elseif (strpbrk($str, '89')) {
			return null;
		} else {
			$base = 8;
			return @octdec($str); // @ a number above PHP_INT_MAX triggers a notice in PHP 8.6
		}
	}


	/**
	 * Decodes PHP string escape sequences (e.g. \n, \x1B, \u{1F600}).
	 * Pass $quote to also unescape the given quote character.
	 */
	public static function decodeEscapeSequences(string $str, ?string $quote): string
	{
		if ($quote !== null) {
			$str = str_replace('\\' . $quote, $quote, $str);
		}

		return preg_replace_callback(
			'~\\\([\\\$nrtfve]|[xX][0-9a-fA-F]{1,2}|[0-7]{1,3}|u\{[0-9a-fA-F]+\})~',
			function ($matches) {
				$ch = $matches[1];
				$replacements = [
					'\\' => '\\',
					'$' => '$',
					'n' => "\n",
					'r' => "\r",
					't' => "\t",
					'f' => "\f",
					'v' => "\v",
					'e' => "\x1B",
				];
				if (isset($replacements[$ch])) {
					return $replacements[$ch];
				} elseif ($ch[0] === 'x' || $ch[0] === 'X') {
					return chr((int) hexdec(substr($ch, 1)));
				} elseif ($ch[0] === 'u') {
					return self::codePointToUtf8((int) hexdec(substr($ch, 2, -1)));
				} else {
					$num = (int) octdec($ch);
					if ($num > 255) {
						throw new CompileException("Octal escape sequence \\$ch is greater than \\377");
					}
					return chr($num);
				}
			},
			$str,
		);
	}


	private static function codePointToUtf8(int $num): string
	{
		return match (true) {
			$num <= 0x7F => chr($num),
			$num <= 0x7FF => chr(($num >> 6) + 0xC0) . chr(($num & 0x3F) + 0x80),
			$num <= 0xFFFF => chr(($num >> 12) + 0xE0) . chr((($num >> 6) & 0x3F) + 0x80) . chr(($num & 0x3F) + 0x80),
			$num <= 0x1FFFFF => chr(($num >> 18) + 0xF0) . chr((($num >> 12) & 0x3F) + 0x80)
				. chr((($num >> 6) & 0x3F) + 0x80) . chr(($num & 0x3F) + 0x80),
			default => throw new CompileException('Invalid UTF-8 codepoint escape sequence: Codepoint too large'),
		};
	}


	/**
	 * Validates the generated PHP code using the given PHP binary as a linter.
	 * Throws CompileException if the code contains syntax errors.
	 */
	public static function checkCode(string $phpBinary, string $code, string $name, string $template): void
	{
		$process = proc_open(
			[$phpBinary, '-l', '-n', '-d', 'html_errors=0'],
			[['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
			$pipes,
			null,
			null,
			['bypass_shell' => true],
		);
		if (!is_resource($process)) {
			throw new CompileException('Unable to check that the generated PHP is correct.');
		}

		fwrite($pipes[0], $code);
		fclose($pipes[0]);
		$output = stream_get_contents($pipes[1]);
		if (!proc_close($process)) {
			return;
		} elseif (!preg_match('~^(?:Fatal|Parse) error: (.+?) in Standard input code on line (\d+)~ms', $output, $m)) {
			throw new CompileException('Unable to check that the generated PHP is correct.');
		}
		throw self::createCodeException($m[1], (int) $m[2], $code, $name, $template);
	}


	/**
	 * Creates exception for generated code refused by PHP. It points to the template,
	 * or to the code itself when the template or the position in it is not known.
	 */
	public static function createCodeException(
		string $message,
		int $line,
		string $code,
		string $name,
		?string $template,
		?\Throwable $previous = null,
	): CompileException
	{
		return $template !== null && ($position = Helpers::findSourcePosition($code, $line))
			? (new CompileException("Error in template: $message", $position, $previous))
				->setSource($template, $name)
			: (new CompileException("Error in generated code: $message", new Position($line, 0), $previous))
				->setSource($code, "$name (compiled)");
	}
}
