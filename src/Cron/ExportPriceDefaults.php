<?php
namespace WaldorfshopErweiterungen\Cron;

use Plenty\Modules\Cron\Contracts\CronHandler;
use Plenty\Modules\Item\Variation\Contracts\VariationRepositoryContract;
use Plenty\Modules\Item\VariationClient\Contracts\VariationClientRepositoryContract;
use Plenty\Modules\Item\VariationSalesPrice\Contracts\VariationSalesPriceRepositoryContract;
use Plenty\Modules\Pim\SearchService\Filter\ClientFilter;
use Plenty\Modules\Pim\SearchService\Filter\VariationBaseFilter;
use Plenty\Modules\Pim\VariationDataInterface\Contracts\VariationDataInterfaceContract;
use Plenty\Modules\Pim\VariationDataInterface\Model\Attributes\VariationBaseAttribute;
use Plenty\Modules\Pim\VariationDataInterface\Model\VariationDataInterfaceContext;
use Plenty\Modules\System\Contracts\WebstoreRepositoryContract;
use Plenty\Plugin\ConfigRepository;
use Plenty\Plugin\Log\Loggable;

/** Supplies a missing native calculation, regardless of UI/import creation. */
class ExportPriceDefaults extends CronHandler
{
    use Loggable;

    const DEFAULT_UUID = 'c998fb22-ae71-595d-92b6-07be411d40b7';
    const KNOWN_UUIDS = [
        self::DEFAULT_UUID,
        '330cc845-afed-5945-8b94-c19cbda7be0e',
        '429f9c3e-0627-5bdb-a38a-01936fb2256d',
        '0a994741-9fed-50bf-99dd-3276accc82c0',
        '3ac5f9a0-bf70-5770-ae44-bb7a04f6feab'
    ];

    public function handle()
    {
        $config = pluginApp(ConfigRepository::class);
        if (!$this->flag($config->get('WaldorfshopErweiterungen.exportPrices.enabled', false))) {
            return;
        }
        try {
            $dryRun = $this->flag($config->get('WaldorfshopErweiterungen.exportPrices.dryRun', true));
            $plentyId = $this->findClient();
            $ids = $this->candidates($plentyId);
            $summary = ['dryRun' => $dryRun, 'candidates' => count($ids), 'assigned' => 0, 'eligible' => 0, 'skipped' => 0, 'errors' => 0];
            foreach ($ids as $id) {
                try {
                    $status = $this->assign($id, $plentyId, $dryRun);
                    $summary[$status]++;
                } catch (\Throwable $e) {
                    $summary['errors']++;
                    $this->getLogger(__METHOD__)->error('ExportPriceDefaults.variantFailed', ['variationId' => $id, 'message' => $e->getMessage()]);
                }
            }
            $this->getLogger(__METHOD__)->info('ExportPriceDefaults.finished', $summary);
        } catch (\Throwable $e) {
            $this->getLogger(__METHOD__)->error('ExportPriceDefaults.failed', ['message' => $e->getMessage()]);
        }
    }

    private function flag($value): bool
    {
        return in_array($value, [true, 1, '1', 'true'], true);
    }

    private function findClient(): int
    {
        $matches = [];
        foreach (pluginApp(WebstoreRepositoryContract::class)->loadAll() as $store) {
            $data = is_array($store) ? $store : $store->toArray();
            if (($data['name'] ?? '') === 'Waldorfshop.eu' && (int)($data['storeIdentifier'] ?? 0) > 0) {
                $matches[] = (int)$data['storeIdentifier'];
            }
        }
        if (count($matches) !== 1) {
            throw new \RuntimeException('Expected exactly one Waldorfshop.eu client. No assignments made.');
        }
        return $matches[0];
    }

    private function candidates(int $plentyId): array
    {
        // Collect before writing: search-index lag must not shift pagination.
        $ids = [];
        for ($page = 1; $page <= 20; $page++) {
            $context = pluginApp(VariationDataInterfaceContext::class);
            $client = pluginApp(ClientFilter::class);
            $client->isVisibleForClient($plentyId);
            $base = pluginApp(VariationBaseFilter::class);
            $base->hasNoAnyPriceCalculationUuid(self::KNOWN_UUIDS);
            $context->addFilter($client);
            $context->addFilter($base);
            $context->addPart(pluginApp(VariationBaseAttribute::class));
            $context->setPage($page, 200);
            $result = pluginApp(VariationDataInterfaceContract::class)->getResult($context);
            $count = 0;
            foreach ($result->get() as $variation) {
                $id = is_array($variation) ? (int)($variation['id'] ?? 0) : (int)$variation->id;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
                $count++;
            }
            if ($count < 200 || $page * 200 >= $result->total()) {
                return array_values($ids);
            }
        }
        // Fail closed rather than silently ignoring a large unexpected backlog.
        throw new \RuntimeException('More than 4000 candidates. Inspect catalogue before enabling assignments.');
    }

    public function assign(int $id, int $plentyId, bool $dryRun): string
    {
        $variations = pluginApp(VariationRepositoryContract::class);
        $variation = $variations->findById($id);
        if ($this->hasCalculation($variation)) {
            return 'skipped';
        }
        // A child can inherit a calculation even when its own UUID is empty.
        $mainId = (int)$variation->mainVariationId;
        if ($mainId > 0 && $mainId !== $id && $this->hasCalculation($variations->findById($mainId))) {
            return 'skipped';
        }
        // Recheck authoritative data; never rely on a stale search hit for writes.
        // findOne() resolved the client ID as a variation in production
        // ("No query results for model Variation 43817"), so read the variation's
        // client links instead; there is no argument order to confuse.
        if (!$this->linkedToClient($id, $plentyId)) {
            return 'skipped';
        }
        try {
            $source = pluginApp(VariationSalesPriceRepositoryContract::class)->show(1, $id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return 'skipped';
        }
        if (!is_numeric($source->price) || (float)$source->price <= 0) {
            return 'skipped';
        }
        if ($dryRun) {
            return 'eligible';
        }
        // Preserve all source/target prices and all other variation settings.
        $variation = $variations->findById($id);
        if ($this->hasCalculation($variation)) {
            return 'skipped';
        }
        $variations->update(['priceCalculationUUID' => self::DEFAULT_UUID], $id);
        return 'assigned';
    }

    private function linkedToClient(int $id, int $plentyId): bool
    {
        $links = pluginApp(VariationClientRepositoryContract::class)->findByVariationId($id);
        if (is_object($links) && method_exists($links, 'all')) {
            $links = $links->all();
        }
        foreach (is_iterable($links) ? $links : [$links] as $link) {
            $data = is_array($link) ? $link : (is_object($link) ? (array)(method_exists($link, 'toArray') ? $link->toArray() : get_object_vars($link)) : []);
            if ((int)($data['plentyId'] ?? 0) === $plentyId) {
                return true;
            }
        }
        return false;
    }

    private function hasCalculation($variation): bool
    {
        return trim((string)$variation->priceCalculationUUID) !== '' || (int)$variation->priceCalculationId > 0;
    }
}
