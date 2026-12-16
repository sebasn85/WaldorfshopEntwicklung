<?php
namespace WaldorfshopErweiterungen\Services;

use Plenty\Modules\Basket\Contracts\BasketRepositoryContract;
use Plenty\Modules\Basket\Contracts\BasketItemRepositoryContract;
use Plenty\Modules\Frontend\Contracts\CurrencyExchangeRepositoryContract;
use Plenty\Modules\Order\Shipping\Contracts\ParcelServicePresetRepositoryContract;
use Plenty\Modules\Webshop\Contracts\CheckoutRepositoryContract;
use Plenty\Modules\Webshop\Contracts\ContactRepositoryContract;
use Plenty\Modules\Webshop\Contracts\SessionStorageRepositoryContract;
use Plenty\Plugin\Application;
use Plenty\Plugin\Log\Loggable;

/** Fixed CHF standard postage for Switzerland; special/combined presets stay native. */
class SwissShippingService
{
    use Loggable;

    const POSTAGE = 6.99;
    const FREE_FROM_NET = 89.00;
    const STANDARD_PROFILES = [6, 22, 27, 29];
    private static $quoting = false;
    private $native = [];

    public static function quoting(): bool { return self::$quoting; }

    public function eligible($basket): bool
    {
        return $basket && !$basket->orderId
            && (int)pluginApp(CheckoutRepositoryContract::class)->getShippingCountryId() === 4
            && count($basket->basketItems) > 0;
    }

    /** Net merchandise only, after promotional discount, never including postage/contribution. */
    public function netValueChf($basket): float
    {
        $net = (float)$basket->itemSumNet;
        $order = pluginApp(SessionStorageRepositoryContract::class)->getOrder();
        if ($order && $order->couponCodeValidation) {
            $net -= (float)$order->couponCodeValidation->salesDiscountNet;
        }
        $currencies = pluginApp(CurrencyExchangeRepositoryContract::class);
        $currency = pluginApp(CheckoutRepositoryContract::class)->getCurrency();
        if ($currency === 'CHF') return max(0, $net);
        if ($currency !== $currencies->getDefaultCurrency()) {
            $net = $currencies->convertToDefaultCurrency($currency, $net);
        }
        return max(0, $currencies->convertFromDefaultCurrency('CHF', $net));
    }

    public function apply($event): void
    {
        if (!self::$quoting) $this->getLogger(self::class)->error('SwissShippingEntryDebug', [
            'eventOrderId'=>$event->getOrderId(), 'eventProfile'=>$event->getShippingProfileId()
        ]);
        if (self::$quoting || $event->getOrderId() > 0) return;
        $profileId = (int)$event->getShippingProfileId();
        $basket = pluginApp(BasketRepositoryContract::class)->load();
        if ((int)pluginApp(CheckoutRepositoryContract::class)->getShippingCountryId() === 4) {
            $this->getLogger(self::class)->error('SwissShippingDebug', [
                'profileId'=>$profileId, 'basketProfile'=>$basket->shippingProfileId,
                'currency'=>$basket->currency, 'checkoutCurrency'=>pluginApp(CheckoutRepositoryContract::class)->getCurrency(),
                'net'=>$basket->itemSumNet, 'items'=>count($basket->basketItems),
                'coupon'=>$basket->shippingDeleteByCoupon
            ]);
        }
        if (!in_array($profileId, self::STANDARD_PROFILES, true)) return;
        if (!$this->eligible($basket) || $basket->shippingDeleteByCoupon) return;
        try {
            // Temporary test-set probe: avoid recursive calculation/cache contamination.
            $native = [6 => 0.0, 22 => 7.99, 27 => 11.99, 29 => 13.99];
            $preset = pluginApp(ParcelServicePresetRepositoryContract::class)->getPresetById($profileId);
            $this->getLogger(self::class)->error('SwissShippingConstraintDebug', [
                'profileId'=>$profileId, 'regions'=>$preset->parcelServiceRegionConstraint->toArray()
            ]);
            $this->getLogger(self::class)->error('SwissShippingNativeDebug', ['native'=>$native]);
            if (!array_key_exists($profileId, $native)) return;
            $free = (int)round($this->netValueChf($basket) * 100) >= 8900;
            $grossTarget = 0.0;
            if (!$free) {
                $currencies = pluginApp(CurrencyExchangeRepositoryContract::class);
                $grossTarget = $currencies->convertToDefaultCurrency('CHF', self::POSTAGE)
                    * $this->shippingTaxFactor($basket);
            }
            $event->addAdditionalFee($grossTarget - $native[$profileId]);
            $this->getLogger(self::class)->error('SwissShippingResultDebug', [
                'profileId'=>$profileId, 'native'=>$native[$profileId], 'target'=>$grossTarget,
                'netChf'=>$this->netValueChf($basket), 'fee'=>$event->getAdditonalFee()
            ]);
        } catch (\Throwable $error) {
            $this->getLogger(self::class)->error('SwissShippingCalculation', ['message'=>$error->getMessage()]);
        }
    }


    /** Apply fixed postage before Plenty calculates the authoritative basket totals. */
    public function applyBasket($event): void
    {
        return; // Temporary isolation probe: use only the shipping calculation hook.
        if (self::$quoting) return;
        $basket = $event->getBasket();
        if (!$this->eligible($basket) || $basket->shippingDeleteByCoupon) return;
        $profileId = (string)$basket->shippingProfileId;
        if (!in_array($profileId, ['6', '22', '27', '29'], true)) return;
        try {
            $native = $this->nativeQuotes($basket);
            if (!isset($native[(int)$profileId])) return;
            $netChf = $this->netValueChf($basket);
            $currencies = pluginApp(CurrencyExchangeRepositoryContract::class);
            $systemTarget = (int)round($netChf * 100) >= 8900 ? 0.0
                : $currencies->convertToDefaultCurrency('CHF', self::POSTAGE);
            $climate = pluginApp(ClimateContributionService::class);
            if ($climate->selected($basket)) {
                $systemTarget += $currencies->convertToDefaultCurrency(
                    pluginApp(CheckoutRepositoryContract::class)->getCurrency(), ClimateContributionService::AMOUNT);
            }
            $grossTarget = $systemTarget * $this->shippingTaxFactor($basket);
            $before = $event->getShippingCosts();
            $event->setShippingCosts($grossTarget);
            $this->getLogger(self::class)->error('SwissShippingBasketResultDebug', [
                'profileId'=>$profileId, 'netChf'=>$netChf, 'before'=>$before,
                'target'=>$grossTarget, 'result'=>$event->getShippingCosts()
            ]);
        } catch (\Throwable $error) {
            $this->getLogger(self::class)->error('SwissShippingBasketCalculation', ['message'=>$error->getMessage()]);
        }
    }

    private function nativeQuotes($basket): array
    {
        $key = json_encode([$basket->currency, $basket->itemSumNet, $basket->couponCode, $basket->basketItems]);
        if (isset($this->native[$key])) return $this->native[$key];
        $classId = pluginApp(ContactRepositoryContract::class)->getContactClassId();
        $params = ['countryId'=>4, 'webstoreId'=>pluginApp(Application::class)->getWebstoreId(),
            'skipCheckForMethodOfPaymentId'=>true];
        self::$quoting = true;
        try {
            $rows = pluginApp(ParcelServicePresetRepositoryContract::class)
                ->getLastWeightedPresetCombinations(clone $basket, $classId, $params);
        } finally {
            self::$quoting = false;
        }
        $native = [];
        foreach ($rows as $row) {
            $id = $row['parcelServicePresetId'] ?? null;
            // A combined profile (e.g. "29_13") must retain all special-goods charges.
            if (!in_array((string)$id, ['6', '22', '27', '29'], true)) continue;
            if (!isset($row['shippingAmount']) || !is_numeric($row['shippingAmount'])) continue;
            $native[(int)$id] = (float)$row['shippingAmount'];
        }
        return $this->native[$key] = $native;
    }

    private function shippingTaxFactor($basket): float
    {
        // The shipping event uses gross system-currency amounts. Export totals remove source VAT.
        if ($basket->shippingAmount > 0 && $basket->shippingAmountNet > 0) {
            return round($basket->shippingAmount / $basket->shippingAmountNet, 3);
        }
        $vat = 0.0;
        foreach (pluginApp(BasketItemRepositoryContract::class)->all() as $item) {
            $vat = max($vat, (float)$item->vat);
        }
        return 1 + $vat / 100;
    }
}
