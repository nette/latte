<?php declare(strict_types=1);
%A%
		echo 'static methods

';
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call(['MyClass', 'method'], []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call(['Name\\MyClass', 'method'], []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call(['Name\\MyClass', 'method'], []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call(['Name\\MyClass', $method], []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo '
-';
%A%
