<?php
namespace Plenty\Modules\Cron\Contracts { abstract class CronHandler {} }
namespace Plenty\Plugin\Log { trait Loggable {} }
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
        public function findOne($client, $id) { if (!$this->allowed) throw new \RuntimeException('Client link removed'); }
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
    $rejected = false;
    try { $job->assign(7, 123, false); } catch (\RuntimeException $e) { $rejected = true; }
    check($rejected && count($v->writes) === 2, 'Removed client link must prevent a write');
    echo "PASS: UI/import assignment, dry run, repeat, existing/inherited/legacy calculations, invalid prices and client scope\n";
}
