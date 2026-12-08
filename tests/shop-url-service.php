<?php
namespace IO\Services {
    class UrlService
    {
        public static $canonical;
        public static $languages = [];
        public static $arguments;
        public function getCanonicalURL($lang = null, $ignoreCanonical = false)
        {
            self::$arguments = [$lang, $ignoreCanonical];
            return self::$canonical;
        }
        public function getLanguageURLs() { return self::$languages; }
        public function unchangedParentMethod() { return 'native URL behavior'; }
    }
}
namespace {
    require __DIR__ . '/../src/Services/ShopUrlService.php';
    $service = new \WaldorfshopErweiterungen\Services\ShopUrlService();
    $checks = 0;
    $expect = function ($condition) use (&$checks) {
        if (!$condition) { throw new \RuntimeException('Checkout URL contract failed at ' . ($checks + 1)); }
        $checks++;
    };
    foreach (['https://www.waldorfshop.eu/nl/kassa/', 'https://www.waldorfshop.eu/nl/kassa'] as $alias) {
        \IO\Services\UrlService::$canonical = $alias;
        $expect($service->getCanonicalURL('nl', true) === 'https://www.waldorfshop.eu/nl/checkout');
        $expect(\IO\Services\UrlService::$arguments === ['nl', true]);
    }
    foreach ([null, '', 'https://www.waldorfshop.eu/checkout', 'https://www.waldorfshop.eu/en/checkout',
        'https://www.waldorfshop.eu/nl/p/artikel_123', 'https://www.waldorfshop.eu/nl/kassa-extra/',
        'https://example.com/nl/kassa/', 'https://www.waldorfshop.eu/nl/kassa/?filter=1'] as $other) {
        \IO\Services\UrlService::$canonical = $other;
        $expect($service->getCanonicalURL() === $other);
        $expect(\IO\Services\UrlService::$arguments === [null, false]);
    }
    \IO\Services\UrlService::$languages = ['x-default'=>'https://www.waldorfshop.eu/checkout',
        'de'=>'https://www.waldorfshop.eu/checkout', 'en'=>'https://www.waldorfshop.eu/en/checkout',
        'fr'=>'https://www.waldorfshop.eu/fr/checkout', 'it'=>'https://www.waldorfshop.eu/it/checkout',
        'es'=>'https://www.waldorfshop.eu/es/checkout', 'nl'=>'https://www.waldorfshop.eu/nl/kassa/'];
    $expected = \IO\Services\UrlService::$languages;
    $expected['nl'] = 'https://www.waldorfshop.eu/nl/checkout';
    $expect($service->getLanguageURLs() === $expected);
    $expect($service->unchangedParentMethod() === 'native URL behavior');
    echo $checks . " checkout URL checks passed\n";
}
