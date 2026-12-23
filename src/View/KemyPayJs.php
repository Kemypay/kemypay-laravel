<?php

declare(strict_types=1);

namespace KemyPay\Laravel\View;

use Illuminate\Contracts\Config\Repository as Config;
use KemyPay\Exception\InvalidArgumentException;
use KemyPay\KemyPayClient;
use KemyPay\Laravel\KemyPayManager;

/**
 * Renders the `@kemypayJs` Blade directive: the kemypay.js script tag, then a client created with your publishable
 * key in `window.kemypay`.
 *
 * ```blade
 * @kemypayJs
 * @kemypayJs(['locale' => app()->getLocale()])
 * @kemypayJs(['nonce' => Vite::cspNonce(), 'global' => 'kemypayClient'])
 * @kemypayJs(['init' => false])    {{-- only the script tag: call KemyPay('pk_…') yourself --}}
 * ```
 *
 * Options: `locale` (one of the 38 languages of kemypay.js; default: the browser language), `nonce` (CSP),
 * `global` (name of the window variable, default `kemypay`), `init` (false = script tag only).
 *
 * A secret key (sk_…) in KEMYPAY_PUBLISHABLE_KEY throws an error instead of rendering: it can never reach a page.
 */
final class KemyPayJs
{
    private const OPTIONS = ['locale', 'nonce', 'global', 'init'];
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    public function __construct(
        private readonly KemyPayManager $kemypay,
        private readonly Config $config,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function render(array $options = []): string
    {
        $unknown = array_diff(array_keys($options), self::OPTIONS);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('@kemypayJs: unknown option(s) %s. Valid options: %s.', implode(', ', $unknown), implode(', ', self::OPTIONS)));
        }

        $url = $this->config->get('kemypay.js.url');
        if (!is_string($url) || !str_starts_with($url, 'https://')) {
            throw new InvalidArgumentException('@kemypayJs: kemypay.js.url must be an https:// URL.');
        }
        $nonce = isset($options['nonce']) && is_string($options['nonce']) && $options['nonce'] !== '' ? ' nonce="' . e($options['nonce']) . '"' : '';
        $integrity = $this->config->get('kemypay.js.integrity');
        $sri = is_string($integrity) && $integrity !== '' ? ' integrity="' . e($integrity) . '" crossorigin="anonymous"' : '';

        $html = '<script src="' . e($url) . '"' . $sri . $nonce . '></script>';
        if (($options['init'] ?? true) === false) {
            return $html;
        }

        $global = $options['global'] ?? 'kemypay';
        if (!is_string($global) || preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $global) !== 1) {
            throw new InvalidArgumentException('@kemypayJs: "global" must be a valid JavaScript variable name.');
        }

        // Checked here: throws for a missing key or a secret key (sk_…), before anything is sent to the browser.
        $publishableKey = $this->kemypay->publishableKey();

        $jsOptions = [];
        if (isset($options['locale']) && is_string($options['locale']) && $options['locale'] !== '') {
            $jsOptions['locale'] = $options['locale'];
        }
        $apiBase = $this->config->get('kemypay.api_base');
        if (is_string($apiBase) && $apiBase !== '' && rtrim($apiBase, '/') !== KemyPayClient::DEFAULT_API_BASE) {
            $jsOptions['apiBase'] = rtrim($apiBase, '/');
        }

        $arguments = json_encode($publishableKey, self::JSON_FLAGS);
        if ($jsOptions !== []) {
            $arguments .= ', ' . json_encode($jsOptions, self::JSON_FLAGS);
        }

        return $html . '<script' . $nonce . '>window.' . $global . ' = KemyPay(' . $arguments . ');</script>';
    }
}
