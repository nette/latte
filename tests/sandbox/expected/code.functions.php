<?php declare(strict_types=1);
%A%
		echo 'functions

';
		echo (LR\Helpers::convertTrusted($ʟ_val = func(), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo '
';
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call('func', []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call('fu' . 'nc', []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = \func(), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo '
';
		echo (LR\Helpers::convertTrusted($ʟ_val = ns\func(), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo '
';
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->prop(func(), 'prop')->prop, 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call(func(), []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call(func(...$this->global->sandbox->args($this->global->sandbox->prop($a, 'prop')->prop)), [func()]), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo "\n";
		echo (LR\Helpers::convertTrusted($ʟ_val = $this->global->sandbox->call(func()['x'], []), 'html') ?? LR\HtmlHelpers::escapeText($ʟ_val)) /* pos %d%:%d% */;
		echo '
-';
%A%
