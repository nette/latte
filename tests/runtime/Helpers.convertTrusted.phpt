<?php declare(strict_types=1);

/**
 * Test: Latte\Runtime\Helpers::convertTrusted()
 */

use Latte\Runtime\{Helpers, Html, TrustedCss, TrustedJavaScript, TrustedXml};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$html = new Html('<b title="x">a &amp; b</b> {{ </script> </textarea> -->');
$nette = Nette\Utils\Html::el('b')->setText('a & b');

// own context, unchanged
Assert::same('<b title="x">a &amp; b</b> {{ </script> </textarea> -->', Helpers::convertTrusted($html, 'html'));
Assert::same('<b>a &amp; b</b>', Helpers::convertTrusted($nette, 'html'));

// converted like included HTML
Assert::same('a &amp; b &#123;&#123;   --&gt;', Helpers::convertTrusted($html, 'html/attr'));
Assert::same(
	'&lt;b title=&quot;x&quot;&gt;a &amp;amp; b&lt;/b&gt; &#123;&#123; &lt;/script&gt; &lt;/textarea&gt; --&gt;',
	Helpers::convertTrusted($html, 'html/attr/html'),
);
Assert::same('<b title="x">a &amp; b</b> {{ </script> &lt;/textarea> -->', Helpers::convertTrusted($html, 'html/rcdata'));
Assert::same('<b title="x">a &amp; b</b> {{ </x-script> </textarea> -->', Helpers::convertTrusted($html, 'html/raw/html'));
Assert::same('<b title="x">a &amp; b</b> {{ </script> </textarea> - - >', Helpers::convertTrusted($html, 'html/comment'));
Assert::same('"<b>a &amp; b<\/b>"', Helpers::convertTrusted($nette, 'html/raw/js'));
Assert::same('"<b>a &amp; b<\/b>"', Helpers::convertTrusted($nette, 'js'));
Assert::same('&quot;&lt;b&gt;a &amp;amp; b&lt;\/b&gt;&quot;', Helpers::convertTrusted($nette, 'html/attr/js'));

// in XML it is XML
Assert::same('<b title="x">a &amp; b</b> {{ </script> </textarea> -->', Helpers::convertTrusted($html, 'xml'));
Assert::same('a &amp; b {{   --&gt;', Helpers::convertTrusted($html, 'xml/attr'));

// no convertor, left to the escaper, which is deprecated
foreach (['html/attr/css', 'html/raw/css', 'html/raw/text', 'html/tag', 'css', 'ical'] as $context) {
	Assert::error(
		fn() => Assert::null(Helpers::convertTrusted($html, $context)),
		E_USER_DEPRECATED,
		'Printing Latte\Runtime\TrustedHtml in context ' . strtoupper($context)
		. ' is deprecated, it will throw an exception because content type HTML cannot be converted to it.',
	);
}

// a text template keeps the markup, which is deprecated
Assert::error(
	fn() => Assert::null(Helpers::convertTrusted($html, 'text')),
	E_USER_DEPRECATED,
	'Printing Latte\Runtime\TrustedHtml in context TEXT is deprecated, it will be converted from content type HTML, which changes the output.',
);

// the whole value of a code attribute is converted as an attribute, which is deprecated
Assert::error(
	fn() => Assert::same('a &amp; b &#123;&#123;   --&gt;', Helpers::convertTrusted($html, 'html/attr/js', htmlContext: 'html/attr')),
	E_USER_DEPRECATED,
	'Printing Latte\Runtime\TrustedHtml in context HTML/ATTR/JS is deprecated, it will be converted from content type HTML, which changes the output.',
);

// Nette\HtmlStringable is a plain string in an attribute and in XML
Assert::null(Helpers::convertTrusted($nette, 'html/attr'));
Assert::null(Helpers::convertTrusted($nette, 'xml'));
Assert::null(Helpers::convertTrusted($nette, 'xml/attr'));

$js = new TrustedJavaScript('if (a < b) alert("</script>")');
$css = new TrustedCss('a { content: "</style>" }');
$xml = new TrustedXml('<a href="x">--></a>');

// own context, unchanged
Assert::same('if (a < b) alert("</script>")', Helpers::convertTrusted($js, 'js'));
Assert::same('a { content: "</style>" }', Helpers::convertTrusted($css, 'css'));
Assert::same('<a href="x">--></a>', Helpers::convertTrusted($xml, 'xml'));

// raw text of <script> and <style>
Assert::same('if (a < b) alert("<\/script>")', Helpers::convertTrusted($js, 'html/raw/js'));
Assert::same('a { content: "<\/style>" }', Helpers::convertTrusted($css, 'html/raw/css'));

// code attributes
Assert::same('if (a &lt; b) alert(&quot;&lt;/script&gt;&quot;)', Helpers::convertTrusted($js, 'html/attr/js'));
Assert::same('a &#123; content: &quot;&lt;/style&gt;&quot; }', Helpers::convertTrusted($css, 'html/attr/css'));

// foreign contexts with a convertor show the code as text
Assert::same('if (a &lt; b) alert("&lt;/script&gt;")', Helpers::convertTrusted($js, 'html'));
Assert::same('if (a &lt; b) alert(&quot;&lt;/script&gt;&quot;)', Helpers::convertTrusted($js, 'html/attr'));
Assert::same('if (a &lt; b) alert("&lt;/script&gt;")', Helpers::convertTrusted($js, 'html/rcdata'));
Assert::same('a &#123; content: &quot;&lt;/style&gt;&quot; }', Helpers::convertTrusted($css, 'html/attr'));
Assert::same('if (a &lt; b) alert(&quot;&lt;/script&gt;&quot;)', Helpers::convertTrusted($js, 'xml'));
Assert::same('&lt;a href=&quot;x&quot;&gt;--&gt;&lt;/a&gt;', Helpers::convertTrusted(new TrustedCss('<a href="x">--></a>'), 'xml/attr'));
Assert::same(' - - >', Helpers::convertTrusted(new TrustedJavaScript('-->'), 'html/comment'));
Assert::same('&amp;lt;b&amp;gt;', Helpers::convertTrusted(new TrustedJavaScript('<b>'), 'html/attr/html'));
Assert::same('--&gt;', Helpers::convertTrusted($xml, 'xml/attr'));
Assert::same('-->', Helpers::convertTrusted($xml, 'text'));

// no convertor
Assert::exception(
	fn() => Helpers::convertTrusted($css, 'html/attr/js'),
	Latte\RuntimeException::class,
	'Cannot print Latte\Runtime\TrustedCss in context HTML/ATTR/JS, content type CSS cannot be converted to it.',
);
Assert::exception(
	fn() => Helpers::convertTrusted($js, 'html/raw/css'),
	Latte\RuntimeException::class,
	'Cannot print Latte\Runtime\TrustedJavaScript in context HTML/RAW/CSS, content type JS cannot be converted to it.',
);
Assert::exception(
	fn() => Helpers::convertTrusted($js, 'html/tag'),
	Latte\RuntimeException::class,
	'Cannot print Latte\Runtime\TrustedJavaScript in context HTML/TAG, %a%',
);
Assert::exception(
	fn() => Helpers::convertTrusted($xml, 'css'),
	Latte\RuntimeException::class,
	'Cannot print Latte\Runtime\TrustedXml in context CSS, content type XML cannot be converted to it.',
);

// XML into HTML goes through the deprecated bridge
Assert::error(
	fn() => Assert::same('<a href="x">--></a>', Helpers::convertTrusted($xml, 'html')),
	E_USER_DEPRECATED,
	'Converting content type XML into HTML is deprecated, XML and HTML will be incompatible.',
);

// other values are left to the escaper
Assert::null(Helpers::convertTrusted('<b>', 'html'));
Assert::null(Helpers::convertTrusted(null, 'html'));
Assert::null(Helpers::convertTrusted(new ArrayObject, 'html'));
Assert::null(Helpers::convertTrusted(new SplFileInfo('a'), 'html/attr'));
