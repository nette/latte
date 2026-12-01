<?php declare(strict_types=1);
%A%
		echo 'object methods

';
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->method($obj, 'method')->method(), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->method($obj, 'method')->{'method'}(), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->method($obj, $ʟ_name0 = $method)->{$ʟ_name0}(), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call([$obj, 'method'], []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call($this->global->sandbox->method($obj, 'method')->method(), []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->prop($this->global->sandbox->method($obj, 'method')->method(), 'prop')->prop, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->prop($this->global->sandbox->call([$obj, 'method'], []), 'prop')->prop, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo '
-';
%A%
