<?php

namespace Plugins\payhip;

use Typemill\Plugin;

class payhip extends Plugin
{
    private $fired = false;
    private $allowedModes = ['link', 'button', 'page'];

    # you can add a licence check here
    public static function setPremiumLicence()
    {
        return 'MAKER';
    }    

    public static function getSubscribedEvents()
    {
        return [
            'onCspLoaded'      => 'onCspLoaded',
            'onShortcodeFound' => 'onShortcodeFound',
        ];
    }

    public function onCspLoaded($csp)
    {
        $settings = $this->getPluginSettings();

        if (!($settings['active'] ?? false)) 
        {
            return;
        }

        $data   = $csp->getData();
        $data[] = 'https://payhip.com';
        $csp->setData($data);
    }

    public function onShortcodeFound($shortcode)
    {
        $data = $shortcode->getData();

        /* register shortcode */
        if (is_array($data) && $data['name'] === 'registershortcode') 
        {
            $data['data']['payhip'] = [
                'product' => 'abc123',
                'mode'    => 'button',
                'text'    => 'Buy now',
                'class'   => ''
            ];
            $shortcode->setData($data);
            return;
        }

        if (!is_array($data) || $data['name'] !== 'payhip')
        {
            return;
        }

        $shortcode->stopPropagation();

        $settings   = $this->getPluginSettings();
        $params     = $data['params'] ?? [];

        /* product validation */
        $productId = $params['product'] ?? null;
        if (!$productId || !preg_match('/^[a-zA-Z0-9]+$/', $productId)) 
        {
            $shortcode->setData('<p style="color:red">Invalid or missing Payhip product ID.</p>');
            return;
        }

        /* mode validation */
        $mode = $params['mode']
            ?? $settings['mode']
            ?? 'button';

        if (!in_array($mode, $this->allowedModes, true))
        {
            $mode = 'button';
        }

        /* text validation */
        $text = $params['text']
            ?? $settings['buttontext']
            ?? 'Buy now';

        $text = trim(strip_tags($text));
        $text = mb_substr($text, 0, 100);

        /* optional css class */
        $class = '';
        if (!empty($params['class']))
        {
            $class = trim(preg_replace('/[^a-zA-Z0-9\-_ ]/', '', $params['class']));
        }

        /* editor placeholder */
        if ($this->adminroute || $this->route === 'api/v1/block')
        {
            $shortcode->setData(
                '<div><p>[:payhip product="' . $productId . '" mode="' . $mode . '" :]</p></div>'
            );
            return;
        }

        $url  = 'https://payhip.com/b/' . $productId;
        $html = '';

        switch ($mode)
        {

            case 'link':
                $html = '<a class="payhip-link ' . $class . '" href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener">'
                      . htmlspecialchars($text)
                      . '</a>';
                break;

            case 'page':
                $html = '<div class="payhip-embed">
                            <iframe
                                src="' . $url . '?embed=true"
                                loading="lazy">
                            </iframe>
                         </div>';
                break;

            case 'button':
            default:
                if (!$this->fired)
                {
                    $this->fired = true;

                    $this->addJS('https://payhip.com/payhip.js');
                    $this->addCSS('/payhip/css/style.css');

                    $bg         = $this->validateCssColor($settings['button_bg'] ?? '', '#2563eb');
                    $textColor  = $this->validateCssColor($settings['button_text'] ?? '', '#ffffff');
                    $border     = $this->validateCssColor($settings['button_border'] ?? '', '#1e40af');
                    $radius     = $this->validateCssLength($settings['button_radius'] ?? '', '4px');
                    $pad        = $this->validateCssLength($settings['button_padding'] ?? '', '0.6em 1.2em');

                    $css = '
                    .payhip-tm .payhip-buy-button {
                        background-color: ' . $bg . ' !important;
                        background-image: none !important;
                        color: ' . $textColor . ' !important;
                        border-color: ' . $border . ' !important;
                        border-radius: ' . $radius . ' !important;
                        padding: ' . $pad . ' !important;
                    }';
                    $this->addInlineCSS($css);

                }

                $html = '
                    <div class="payhip-tm">
                        <a href="' . $url . '" class="payhip-buy-button ' . $class . '" data-theme="green" data-product="' . $productId . '">
                            ' . htmlspecialchars($text) . '
                        </a>
                    </div>';
                break;
        }

        $shortcode->setData($html);
    }

    private function validateCssColor(string $value, string $default): string
    {
        if (preg_match('/^#([0-9A-Fa-f]{3}){1,2}$/', $value))
        {
            return $value;
        }
        return $default;
    }

    private function validateCssLength(string $value, string $default): string
    {
        $tokens = preg_split('/\s+/', trim($value));
        if (empty($tokens))
        {
            return $default;
        }

        foreach ($tokens as $token)
        {
            if (!preg_match('/^((\d+(\.\d+)?)(px|em|rem|ex|ch|vw|vh|vmin|vmax|%|cm|mm|in|pt|pc)|0(\.0+)?)$/', $token))
            {
                return $default;
            }
        }

        return $value;
    }
}
