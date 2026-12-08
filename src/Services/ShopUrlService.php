<?php
namespace WaldorfshopErweiterungen\Services;

use IO\Services\UrlService;

/** Use the working Dutch checkout route in every consumer of IO's URL service. */
class ShopUrlService extends UrlService
{
    private function checkoutAlias($url)
    {
        if ($url === 'https://www.waldorfshop.eu/nl/kassa/' ||
            $url === 'https://www.waldorfshop.eu/nl/kassa') {
            return 'https://www.waldorfshop.eu/nl/checkout';
        }
        return $url;
    }

    public function getCanonicalURL($lang = null, $ignoreCanonical = false)
    {
        return $this->checkoutAlias(parent::getCanonicalURL($lang, $ignoreCanonical));
    }

    public function getLanguageURLs()
    {
        $urls = parent::getLanguageURLs();
        foreach ($urls as $language => $url) {
            $urls[$language] = $this->checkoutAlias($url);
        }
        return $urls;
    }
}
