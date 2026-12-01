<?php declare(strict_types=1);

/**
 * Test: Latte\Runtime\Helpers::convertTrusted()
 */

use Latte\Runtime\{Helpers, Html};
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

// no convertor, left to the escaper
Assert::null(Helpers::convertTrusted($html, 'html/attr/css'));
Assert::null(Helpers::convertTrusted($html, 'html/raw/css'));
Assert::null(Helpers::convertTrusted($html, 'html/raw/text'));
Assert::null(Helpers::convertTrusted($html, 'html/tag'));
Assert::null(Helpers::convertTrusted($html, 'css'));
Assert::null(Helpers::convertTrusted($html, 'ical'));

// a text template keeps the markup
Assert::null(Helpers::convertTrusted($html, 'text'));

// Nette\HtmlStringable is a plain string in an attribute and in XML
Assert::null(Helpers::convertTrusted($nette, 'html/attr'));
Assert::null(Helpers::convertTrusted($nette, 'xml'));
Assert::null(Helpers::convertTrusted($nette, 'xml/attr'));

// other values are left to the escaper
Assert::null(Helpers::convertTrusted('<b>', 'html'));
Assert::null(Helpers::convertTrusted(null, 'html'));
Assert::null(Helpers::convertTrusted(new ArrayObject, 'html'));
Assert::null(Helpers::convertTrusted(new SplFileInfo('a'), 'html/attr'));
