<?php
declare(strict_types=1);

namespace Plenty\Plugin\Log {
    trait Loggable {
        public function getLogger($name) { return new \SwissTestLogger(); }
    }
}

namespace WaldorfshopErweiterungen\Services {
    class ClimateContributionService {
        const AMOUNT = 0.50;
        public $accepted = false;
        public function selected($basket): bool { return $this->accepted; }
    }
}

namespace {
    class SwissTestLogger {
        public function error($code, $details = []) {
            if (strpos($code, 'Calculation') !== false) {
                throw new \RuntimeException($code . ': ' . json_encode($details));
            }
        }
    }
    class SwissTestEvent {
        private $basket;
        private $shipping;
        public function __construct($basket, float $shipping) {
            $this->basket = $basket;
            $this->shipping = $shipping;
        }
        public function getBasket() { return $this->basket; }
        public function getShippingCosts(): float { return $this->shipping; }
        public function setShippingCosts(float $shipping): self {
            $this->shipping = $shipping;
            return $this;
        }
    }

    $checkout = new class {
        public $country = 4;
        public $currency = 'CHF';
        public function getShippingCountryId() { return $this->country; }
        public function getCurrency() { return $this->currency; }
    };
    $currencies = new class {
        public function getDefaultCurrency() { return 'EUR'; }
        public function convertFromDefaultCurrency($currency, $amount) {
            return $amount * ($currency === 'CHF' ? 1.3 : 1.0);
        }
        public function convertToDefaultCurrency($currency, $amount) {
            return $amount / ($currency === 'CHF' ? 1.3 : 1.0);
        }
    };
    $session = new class {
        public $discount = 0.0;
        public function getOrder() {
            return (object)['couponCodeValidation' => (object)['salesDiscountNet' => $this->discount]];
        }
    };
    $presets = new class {
        public $rows = [['parcelServicePresetId' => 29, 'shippingAmount' => 13.99]];
        public function getLastWeightedPresetCombinations($basket, $classId, $params) {
            return $this->rows;
        }
    };
    $items = new class {
        public $vats = [0];
        public function all() {
            return array_map(function ($vat) { return (object)['vat' => $vat]; }, $this->vats);
        }
    };
    $climate = new \WaldorfshopErweiterungen\Services\ClimateContributionService();
    $services = [
        'Plenty\\Modules\\Webshop\\Contracts\\CheckoutRepositoryContract' => $checkout,
        'Plenty\\Modules\\Frontend\\Contracts\\CurrencyExchangeRepositoryContract' => $currencies,
        'Plenty\\Modules\\Webshop\\Contracts\\SessionStorageRepositoryContract' => $session,
        'Plenty\\Modules\\Order\\Shipping\\Contracts\\ParcelServicePresetRepositoryContract' => $presets,
        'Plenty\\Modules\\Basket\\Contracts\\BasketItemRepositoryContract' => $items,
        'WaldorfshopErweiterungen\\Services\\ClimateContributionService' => $climate,
        'Plenty\\Modules\\Webshop\\Contracts\\ContactRepositoryContract' => new class {
            public function getContactClassId() { return 1; }
        },
        'Plenty\\Plugin\\Application' => new class {
            public function getWebstoreId() { return 1; }
        }
    ];
    function pluginApp($class) {
        global $services;
        if (!isset($services[$class])) throw new \RuntimeException('Unexpected dependency: ' . $class);
        return $services[$class];
    }
    require __DIR__ . '/../src/Services/SwissShippingService.php';

    function basket(float $net = 75.0) {
        return (object)[
            'id' => 1, 'orderId' => 0, 'currency' => 'CHF',
            'shippingProfileId' => 29, 'itemSumNet' => $net,
            'couponCode' => '', 'shippingDeleteByCoupon' => false,
            'shippingAmount' => 18.19, 'shippingAmountNet' => 18.19,
            'basketItems' => [(object)['vat' => 0]]
        ];
    }
    $checks = 0;
    function expectShipping($basket, float $expectedSystemGross, string $message, float $native = 13.99) {
        global $checks;
        $event = new SwissTestEvent($basket, $native);
        $service = new \WaldorfshopErweiterungen\Services\SwissShippingService();
        $service->applyBasket($event);
        if (abs($event->getShippingCosts() - $expectedSystemGross) > 0.000001) {
            throw new \RuntimeException($message . ': expected ' . $expectedSystemGross
                . ', got ' . $event->getShippingCosts());
        }
        $checks++;
    }

    expectShipping(basket(88.99), 6.99 / 1.3, 'CHF 88.99 costs exactly CHF 6.99');
    expectShipping(basket(89.00), 0.0, 'CHF 89 is free');
    expectShipping(basket(100.00), 0.0, 'Above CHF 89 is free');
    $session->discount = 0.01;
    expectShipping(basket(89), 6.99 / 1.3, 'Discount lowers net merchandise below the threshold');
    $session->discount = 0.0;

    $b = basket(75);
    $b->currency = 'EUR';
    expectShipping($b, 6.99 / 1.3, 'Checkout currency governs CHF merchandise despite raw basket currency');

    $climate->accepted = true;
    expectShipping(basket(88.99), 7.49 / 1.3, 'Contribution does not make CHF 88.99 merchandise free');
    expectShipping(basket(89), 0.50 / 1.3, 'Contribution is retained with free shipping');
    $climate->accepted = false;

    $b = basket();
    $b->shippingAmount = 11.9;
    $b->shippingAmountNet = 10.0;
    expectShipping($b, 6.99 / 1.3 * 1.19, 'Source VAT is compensated for net export display');
    $b->shippingAmount = 0.0;
    $b->shippingAmountNet = 0.0;
    $items->vats = [7, 19];
    expectShipping($b, 6.99 / 1.3 * 1.19, 'Mixed source VAT fallback preserves fixed net export postage');
    $items->vats = [0];

    $checkout->currency = 'EUR';
    expectShipping(basket(60), 6.99 / 1.3, 'EUR basket uses the CHF merchandise threshold');
    expectShipping(basket(68.50), 0.0, 'EUR equivalent above CHF 89 is free');
    $climate->accepted = true;
    expectShipping(basket(60), 6.99 / 1.3 + 0.50, 'EUR contribution remains fixed in EUR');
    $climate->accepted = false;
    $checkout->currency = 'CHF';

    $b = basket();
    $b->shippingProfileId = 13;
    expectShipping($b, 13.99, 'Special goods are excluded');
    $b->shippingProfileId = '29_13';
    expectShipping($b, 13.99, 'Combined profile is never cast to a standard profile');
    $b->shippingProfileId = 29;
    $presets->rows = [['parcelServicePresetId' => '29_13', 'shippingAmount' => 29.99]];
    expectShipping($b, 13.99, 'Unavailable standalone standard profile is excluded');
    $presets->rows = [['parcelServicePresetId' => 29, 'shippingAmount' => 13.99]];

    $checkout->country = 1;
    expectShipping(basket(), 13.99, 'Other countries remain native');
    $checkout->country = 4;
    $b = basket();
    $b->orderId = 42;
    expectShipping($b, 13.99, 'Existing orders are not recalculated');
    $b = basket();
    $b->basketItems = [];
    expectShipping($b, 13.99, 'Empty basket is excluded');
    $b = basket();
    $b->shippingDeleteByCoupon = true;
    expectShipping($b, 0.0, 'Free-shipping coupon remains free', 0.0);

    echo "Swiss shipping contracts: " . $checks . " passed\n";
}
