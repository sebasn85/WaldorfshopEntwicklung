<?php
namespace WaldorfshopErweiterungen\Api;

use IO\Api\ApiResource;
use Plenty\Plugin\Http\Response;
use WaldorfshopErweiterungen\Services\ClimateContributionService;

class ClimateContributionResource extends ApiResource
{
    public function index(): Response
    {
        $state = pluginApp(ClimateContributionService::class)->state(true);
        // Ceres applies these authoritative amounts before the checkbox is enabled.
        $this->response->eventData['AfterBasketChanged'] = ['basket' => null];
        $this->response->eventData['CheckoutChanged'] = ['checkout' => null];
        if ((string)$this->request->get('diagnostics') === '1') {
            $state['calculationDiagnostic'] = pluginApp(ClimateContributionService::class)->calculationDiagnostics();
            $state['orderDiagnostic'] = pluginApp(\WaldorfshopErweiterungen\Services\ClimateOrderService::class)->diagnostics();
        }
        return $this->response->create($state, 200);
    }

    public function store(): Response
    {
        $selected = $this->request->get('selected');
        if (!is_bool($selected)) {
            return $this->response->create(['error' => 'Bitte wähle den Versandbeitrag erneut.'], 422);
        }
        try {
            $state = pluginApp(ClimateContributionService::class)->setSelected(
                $selected,
                (int)$this->request->get('basketId', 0)
            );
            // ApiResponse enriches this event with authoritative basket and checkout data.
            $this->response->eventData['AfterBasketChanged'] = ['basket' => null];
            return $this->response->create($state, 200);
        } catch (\RuntimeException $error) {
            return $this->response->create(['error' => $error->getMessage()], 409);
        }
    }
}
