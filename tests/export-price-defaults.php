<?php
namespace Plenty\Modules\Cron\Contracts { abstract class CronHandler {} }
namespace Plenty\Plugin\Log { trait Loggable { private function getLogger($name) { return \pluginApp('logger'); } } }
namespace Illuminate\Database\Eloquent { class ModelNotFoundException extends \RuntimeException {} }
namespace {
    $services = [];
    function pluginApp($name) { global $services; return $services[$name]; }
    require __DIR__ . '/../src/Cron/ExportPriceDefaults.php';
    class Variations {
        public $items = [];
        public $writes = [];
        public function findById($id) { return $this->items[$id]; }
        public function update($data, $id) { $this->writes[] = [$id, $data]; $this->items[$id]->priceCalculationUUID = $data['priceCalculationUUID']; }
    }
    class Clients {
        public $allowed = true;
        public $collection = false;
        // Production findOne() treated the client ID as a variation ID; the job must not depend on it.
        public function findOne($client, $id) { throw new \RuntimeException('No query results for model [Variation] ' . $client); }
        public function findByVariationId($id) {
            $rows = $this->allowed ? [(object)['plentyId' => 123, 'variationId' => $id], ['plentyId' => 555, 'variationId' => $id]] : [['plentyId' => 555, 'variationId' => $id]];
            return $this->collection ? new class($rows) { private $r; function __construct($r) { $this->r = $r; } function all() { return $this->r; } } : $rows;
        }
    }
    class Prices {
        public $price = 25;
        public function show($price, $id) {
            if ($this->price === null) throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
            return (object)['price' => $this->price];
        }
    }
    $v = new Variations(); $c = new Clients(); $p = new Prices();
    $services['Plenty\\Modules\\Item\\Variation\\Contracts\\VariationRepositoryContract'] = $v;
    $services['Plenty\\Modules\\Item\\VariationClient\\Contracts\\VariationClientRepositoryContract'] = $c;
    $services['Plenty\\Modules\\Item\\VariationSalesPrice\\Contracts\\VariationSalesPriceRepositoryContract'] = $p;
    $job = new \WaldorfshopErweiterungen\Cron\ExportPriceDefaults();
    function fresh($id, $main = 0, $uuid = '', $old = 0) {
        return (object)['id' => $id, 'mainVariationId' => $main, 'priceCalculationUUID' => $uuid, 'priceCalculationId' => $old];
    }
    function check($condition, $message) { if (!$condition) throw new \RuntimeException($message); }
    $v->items[1] = fresh(1);
    check($job->assign(1, 123, true) === 'eligible' && count($v->writes) === 0, 'Dry run must not write');
    check($job->assign(1, 123, false) === 'assigned', 'Manual creation should receive a calculation');
    check($v->writes[0] === [1, ['priceCalculationUUID' => $job::DEFAULT_UUID]], 'Only UUID may change');
    check($job->assign(1, 123, false) === 'skipped' && count($v->writes) === 1, 'Retry must be idempotent');
    $v->items[2] = fresh(2);
    check($job->assign(2, 123, false) === 'assigned', 'Import creation should receive the same calculation');
    $v->items[3] = fresh(3, 0, 'custom-school-prices');
    check($job->assign(3, 123, false) === 'skipped', 'Preserve an imported special calculation');
    $v->items[4] = fresh(4, 3);
    check($job->assign(4, 123, false) === 'skipped', 'Preserve inherited special calculations');
    $v->items[5] = fresh(5, 0, '', 9);
    check($job->assign(5, 123, false) === 'skipped', 'Preserve legacy calculations');
    foreach ([null, 0, -1, 'invalid'] as $bad) {
        $v->items[6] = fresh(6); $p->price = $bad;
        check($job->assign(6, 123, false) === 'skipped', 'Do not manufacture a source price');
    }
    $p->price = 9.95; $v->items[7] = fresh(7); $c->allowed = false;
    check($job->assign(7, 123, false) === 'skipped' && count($v->writes) === 2, 'Removed client link must prevent a write');
    $c->allowed = true; $c->collection = true;
    check($job->assign(7, 123, true) === 'eligible', 'Collection of client links is accepted');
    check($job->assign(7, 555, true) === 'eligible' && $job->assign(7, 777, true) === 'skipped', 'Only the requested client counts');
    $c->collection = false; $c->allowed = false;
    class Settings { public $enabled = false; public $dryRun = true; public function get($key, $default) { return substr($key, -7) === 'enabled' ? $this->enabled : $this->dryRun; } }
    class Stores { public $loads = 0; public $items = [['name' => 'Waldorfshop.eu', 'storeIdentifier' => 123]]; public function loadAll() { $this->loads++; return $this->items; } }
    class Filter { public function isVisibleForClient($id) {} public function hasNoAnyPriceCalculationUuid($ids) {} }
    class Context { public $page = 1; public function addFilter($f) {} public function addPart($part) {} public function setPage($page, $size) { $this->page = $page; } }
    class Data {
        public function getResult($context) { return $this; }
        public function get() { return [(object)['id' => 8], (object)['id' => 8], ['id' => 9]]; }
        public function total() { return 3; }
    }
    class Logger {
        public $messages = [];
        public function info($key, $data) { $this->messages[] = [$key, $data]; }
        public function error($key, $data) { $this->messages[] = [$key, $data]; }
    }
    $cfg = new Settings(); $stores = new Stores(); $logger = new Logger();
    $services['Plenty\\Plugin\\ConfigRepository'] = $cfg;
    $services['Plenty\\Modules\\System\\Contracts\\WebstoreRepositoryContract'] = $stores;
    $services['Plenty\\Modules\\Pim\\SearchService\\Filter\\ClientFilter'] = new Filter();
    $services['Plenty\\Modules\\Pim\\SearchService\\Filter\\VariationBaseFilter'] = new Filter();
    $services['Plenty\\Modules\\Pim\\VariationDataInterface\\Model\\VariationDataInterfaceContext'] = new Context();
    $services['Plenty\\Modules\\Pim\\VariationDataInterface\\Model\\Attributes\\VariationBaseAttribute'] = new \stdClass();
    $services['Plenty\\Modules\\Pim\\VariationDataInterface\\Contracts\\VariationDataInterfaceContract'] = new Data();
    $services['logger'] = $logger;
    $job->handle();
    check($stores->loads === 0, 'Disabled automation must make no catalogue queries');
    $cfg->enabled = true; $c->allowed = true;
    $v->items[8] = fresh(8); $v->items[9] = fresh(9);
    $job->handle();
    check(count($v->writes) === 2 && end($logger->messages)[1]['eligible'] === 2, 'Dry run must deduplicate candidates without writes');
    $cfg->dryRun = false; $job->handle();
    check(count($v->writes) === 4 && end($logger->messages)[1]['assigned'] === 2, 'Enabled cron must assign both creation routes');
    $stores->items[] = ['name' => 'Waldorfshop.eu', 'storeIdentifier' => 999];
    $job->handle();
    check(count($v->writes) === 4 && end($logger->messages)[0] === 'ExportPriceDefaults.failed', 'Ambiguous clients must fail closed');
    echo "PASS: UI/import assignment, dry run, repeat, existing/inherited/legacy calculations, invalid prices, scope, disabled cron, deduplication and ambiguous clients\n";
}
