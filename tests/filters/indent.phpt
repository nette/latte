<?php declare(strict_types=1);

/**
 * Test: Latte\Essential\Filters::indent()
 */

use Latte\ContentType;
use Latte\Essential\Filters;
use Latte\Runtime\FilterInfo;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


test('text indentation', function () {
	$info = new FilterInfo(ContentType::Text);
	Assert::same('', Filters::indent($info, ''));
	Assert::same("\n", Filters::indent($info, "\n"));
	Assert::same("\tword", Filters::indent($info, 'word'));
	Assert::same("\n\tword", Filters::indent($info, "\nword"));
	Assert::same("\n\tword", Filters::indent($info, "\nword"));
	Assert::same("\n\tword\n", Filters::indent($info, "\nword\n"));
	Assert::same("\r\n\tword\r\n", Filters::indent($info, "\r\nword\r\n"));
	Assert::same("\r\n\t\tword\r\n", Filters::indent($info, "\r\nword\r\n", 2));
	Assert::same("\r\n      word\r\n", Filters::indent($info, "\r\nword\r\n", 2, '   '));
});


test('HTML indentation', function () {
	$info = new FilterInfo(ContentType::Html);
	Assert::same('', Filters::indent($info, ''));
	Assert::same("\n", Filters::indent($info, "\n"));
	Assert::same("\tword", Filters::indent($info, 'word'));
	Assert::same("\n\tword", Filters::indent($info, "\nword"));
	Assert::same("\n\tword", Filters::indent($info, "\nword"));
	Assert::same("\n\tword\n", Filters::indent($info, "\nword\n"));
	Assert::same("\r\n\tword\r\n", Filters::indent($info, "\r\nword\r\n"));
	Assert::same("\r\n\t\tword\r\n", Filters::indent($info, "\r\nword\r\n", 2));
	Assert::same("\r\n      word\r\n", Filters::indent($info, "\r\nword\r\n", 2, '   '));
});


test('content of <textarea> and <pre> is kept', function () {
	$info = new FilterInfo(ContentType::Html);
	Assert::same("\t<pre>\n a\n\tb\n</pre>\n\tc", Filters::indent($info, "<pre>\n a\n\tb\n</pre>\nc"));
	Assert::same("\t<TextArea\nrows=1>\na</TEXTAREA\n\t>\n\tb", Filters::indent($info, "<TextArea\nrows=1>\na</TEXTAREA\n>\nb"));
	Assert::same("\t<pre>\n<textarea>\n</pre>\n\ta</textarea>\n\tb", Filters::indent($info, "<pre>\n<textarea>\n</pre>\na</textarea>\nb"));
	Assert::same(
		"\t<textarea>\n<pre>\n</textarea>\n\ta<pre>\nb</pre>",
		Filters::indent($info, "<textarea>\n<pre>\n</textarea>\na<pre>\nb</pre>"),
	);
	Assert::same("\t<pre>\n\ta<textarea>\nb</textarea>\n\tc", Filters::indent($info, "<pre>\na<textarea>\nb</textarea>\nc")); // unclosed
	Assert::same("\t</pre>\n\ta<pre>\n\tb", Filters::indent($info, "</pre>\na<pre>\nb"));
});


test('indentation characters are not interpreted as regexp backreferences', function () {
	$info = new FilterInfo(ContentType::Text);
	Assert::same('$0word', Filters::indent($info, 'word', 1, '$0'));
	Assert::same('\1word', Filters::indent($info, 'word', 1, '\1'));
});
