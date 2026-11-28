%A%
		echo (LR\Helpers::convertTrusted($ʟ_val = $el, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $el2, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo '

<p';
		echo LR\HtmlHelpers::formatAttribute(' val', $xss) /* pos %d%:%d% */;
		echo ' > </p>
<p';
		echo LR\HtmlHelpers::formatJsAttribute(' onclick', $xss) /* pos %d%:%d% */;
		echo '> </p>
<p';
		echo LR\HtmlHelpers::formatJsAttribute(' ONCLICK', $xss) /* pos %d%:%d% */;
		echo ' ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $xss, 'html/tag') ?? LR\HtmlHelpers::escapeTag($ʟ_val)) /* pos %d%:%d% */;
		echo '> </p>

<STYLE type="text/css">
<!--
#';
		echo (LR\Helpers::convertTrusted($ʟ_val = $xss, 'html/raw/css') ?? LR\Helpers::escapeCss($ʟ_val)) /* pos %d%:%d% */;
		echo ' {
	background: blue;
}
-->
</STYLE>

<script>
<!--
alert(\'</div>\');

var prop = ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $people, 'html/raw/js') ?? LR\Helpers::escapeJs($ʟ_val)) /* pos %d%:%d% */;
		echo ';

document.getElementById(';
		echo (LR\Helpers::convertTrusted($ʟ_val = $xss, 'html/raw/js') ?? LR\Helpers::escapeJs($ʟ_val)) /* pos %d%:%d% */;
		echo ').style.backgroundColor = \'red\';

var html = ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $el, 'html/raw/js') ?? LR\Helpers::escapeJs($ʟ_val)) /* pos %d%:%d% */;
		echo ' || ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $el2, 'html/raw/js') ?? LR\Helpers::escapeJs($ʟ_val)) /* pos %d%:%d% */;
		echo ';
-->
</script>

<SCRIPT>
/* <![CDATA[ */

var prop2 = ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $people, 'html/raw/js') ?? LR\Helpers::escapeJs($ʟ_val)) /* pos %d%:%d% */;
		echo ';

/* ]]> */
</SCRIPT>

<p onclick=\'alert(';
		echo (LR\Helpers::convertTrusted($ʟ_val = $xss, 'html/attr/js') ?? LR\HtmlHelpers::escapeAttr(LR\Helpers::escapeJs($ʟ_val))) /* pos %d%:%d% */;
		echo ');alert("hello");\'';
		echo LR\HtmlHelpers::formatAttribute('
 title', $xss) /* pos %d%:%d% */;
		echo '
 STYLE="color:';
		echo (LR\Helpers::convertTrusted($ʟ_val = $xss, 'html/attr/css') ?? LR\HtmlHelpers::escapeAttr(LR\Helpers::escapeCss($ʟ_val))) /* pos %d%:%d% */;
		echo ';"';
		echo LR\HtmlHelpers::formatListAttribute('
 rel', $xss) /* pos %d%:%d% */;
		echo '
 onblur="alert(';
		echo (LR\Helpers::convertTrusted($ʟ_val = $xss, 'html/attr/js') ?? LR\HtmlHelpers::escapeAttr(LR\Helpers::escapeJs($ʟ_val))) /* pos %d%:%d% */;
		echo ')"
 alt=\'';
		echo (LR\Helpers::convertTrusted($ʟ_val = $el, 'html/attr') ?? LR\HtmlHelpers::escapeAttr($ʟ_val)) /* pos %d%:%d% */;
		echo ' ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $el2, 'html/attr') ?? LR\HtmlHelpers::escapeAttr($ʟ_val)) /* pos %d%:%d% */;
		echo '\'
 onfocus="alert(';
		echo (LR\Helpers::convertTrusted($ʟ_val = $el, 'html/attr/js') ?? LR\HtmlHelpers::escapeAttr(LR\Helpers::escapeJs($ʟ_val))) /* pos %d%:%d% */;
		echo ')"
>click on me ';
		echo (LR\Helpers::convertTrusted($ʟ_val = $xss, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo '</p>';
%A%
