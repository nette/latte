<?php declare(strict_types=1);
%A%
		echo 'optional chaining

';
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->prop($obj, 'prop')?->prop, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 3:1 */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->method($obj, 'bar')?->bar(), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos 4:1 */;
		echo '
-';
%A%
