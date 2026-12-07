<?php
namespace WaldorfshopErweiterungen\Services;

use Plenty\Modules\Basket\Contracts\BasketRepositoryContract;
use Plenty\Modules\Order\Shipping\Contracts\ParcelServicePresetRepositoryContract;
use Plenty\Modules\Webshop\Contracts\ContactRepositoryContract;
use Plenty\Plugin\Application;
use Plenty\Plugin\Log\Loggable;

/** Use native parcel tariffs, with a GBP 149 free-shipping threshold for GB. */
class GbpShippingPolicy
{
    use Loggable;

    const THRESHOLD = 149.00;
    const PROFILES = [22, 27, 29];
    private static $quoting = false;
    private static $cache = [];

    public function eligible($basket): bool
    {
        return $basket && !$basket->orderId
            && $basket->currency === 'GBP' && (int)$basket->shippingCountryId === 12
            && !$basket->shippingDeleteByCoupon && empty($basket->couponCode)
            && in_array(pluginApp(Application::class)->getPluginSetId(), [449], true);
    }

    public function apply($event)
    {
        if (self::$quoting || $event->getOrderId() > 0) return;
        $basket = pluginApp(BasketRepositoryContract::class)->load();
        if (!$this->eligible($basket)) return;
        try {
            $quotes = $this->quotes($basket);
            $id = (int)$event->getShippingProfileId();
            if (!isset($quotes[$id])) return;
            $delta = $quotes[$id]['correction'];
            if (abs($delta) >= 0.0001) $event->addAdditionalFee($delta);
        } catch (\Throwable $error) {
            $this->getLogger(self::class)->error('WaldorfshopErweiterungen::GbpShippingPolicy.failed', ['message' => $error->getMessage()]);
        }
    }

    private function normalized(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $id = $row['parcelServicePresetId'] ?? null;
            // Combined presets and special freight must keep native handling.
            if (!is_numeric($id) || !in_array((int)$id, self::PROFILES, true)) continue;
            if (!isset($row['shippingAmount']) || !is_numeric($row['shippingAmount'])) continue;
            $result[(int)$id] = (float)$row['shippingAmount'];
        }
        return $result;
    }

    public function quotes($basket): array
    {
        if (self::$quoting || !$this->eligible($basket)) return [];
        $key = $basket->id.'|'.$basket->currency.'|'.$basket->shippingCountryId.'|'.$basket->itemSum.'|'.$basket->itemSumNet;
        if (isset(self::$cache[$key])) return self::$cache[$key];
        $repo = pluginApp(ParcelServicePresetRepositoryContract::class);
        $classId = pluginApp(ContactRepositoryContract::class)->getContactClassId();
        $params = ['countryId' => 12, 'webstoreId' => pluginApp(Application::class)->getWebstoreId(), 'skipCheckForMethodOfPaymentId' => true];
        $low = clone $basket;
        $high = clone $basket;
        foreach (['itemSum', 'itemSumNet', 'basketAmount', 'basketAmountNet'] as $field) {
            $low->$field = 0.01;
            $high->$field = 1000000.00;
        }
        self::$quoting = true;
        try {
            $paid = $this->normalized($repo->getLastWeightedPresetCombinations($low, $classId, $params));
            $free = $this->normalized($repo->getLastWeightedPresetCombinations($high, $classId, $params));
        } finally {
            // End with the original basket so native last-quote caches are restored.
            try {
                $native = $this->normalized($repo->getLastWeightedPresetCombinations(clone $basket, $classId, $params));
            } finally {
                self::$quoting = false;
            }
        }
        $result = [];
        foreach ($native as $id => $amount) {
            if (!isset($paid[$id], $free[$id]) || $paid[$id] <= 0 || abs($free[$id]) > 0.0001) continue;
            $target = (int)round($basket->itemSum * 100) >= 14900 ? 0.0 : $paid[$id];
            $result[$id] = ['native' => $amount, 'paid' => $paid[$id], 'free' => $free[$id], 'target' => $target, 'correction' => round($target - $amount, 4)];
        }
        self::$cache[$key] = $result;
        return $result;
    }

    /** Preview-only inspection, no addresses, customer data or catalogue writes. */
    public function preview(): array
    {
        $app = pluginApp(Application::class);
        if ($app->getPluginSetId() !== 449) return ['available' => false];
        $basket = pluginApp(BasketRepositoryContract::class)->load();
        return ['available' => true, 'set' => $app->getPluginSetId(), 'webstoreId' => $app->getWebstoreId(), 'plentyId' => $app->getPlentyId(), 'currency' => $basket->currency, 'country' => $basket->shippingCountryId, 'itemSum' => $basket->itemSum, 'itemSumNet' => $basket->itemSumNet, 'shipping' => $basket->shippingAmount, 'shippingNet' => $basket->shippingAmountNet, 'profileId' => $basket->shippingProfileId, 'eligible' => $this->eligible($basket), 'quotes' => $this->quotes($basket)];
    }
}
