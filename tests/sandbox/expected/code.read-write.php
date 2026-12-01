<?php declare(strict_types=1);
%A%
		echo 'read-write

';
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->prop($obj, 'bar')->bar++, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->prop($obj, 'static')::$static++, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo '
-';
%A%
