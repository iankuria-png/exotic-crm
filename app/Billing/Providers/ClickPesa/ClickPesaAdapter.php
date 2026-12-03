<?php

namespace App\Billing\Providers\ClickPesa;

use App\Billing\Providers\AbstractProviderAdapter;
use App\Billing\Providers\ProviderDefinition;
use App\Billing\Support\BillingRail;
use App\Billing\Support\BillingSurface;
use App\Billing\Support\ExecutionMode;
use App\Billing\Support\ProviderCapability;
use App\Billing\Support\ProviderCapabilitySet;
use App\Billing\Support\ProviderFamily;
use App\Billing\Support\ProviderOperationType;
use App\Billing\Support\SettlementSemantics;
use App\Billing\Support\TransportMode;

class ClickPesaAdapter extends AbstractProviderAdapter
{
    protected function makeDefinition(): ProviderDefinition
    {
        return new ProviderDefinition(
            key: 'clickpesa',
            label: 'ClickPesa',
            family: ProviderFamily::Clickpesa,
            capabilities: new ProviderCapabilitySet(
                capabilities: [ProviderCapability::Webhooks, ProviderCapability::StatusQueries, ProviderCapability::Polling],
                surfaces: [BillingSurface::ContactUnlock, BillingSurface::PremiumContent],
                rails: [BillingRail::MobileMoney],
                transportModes: [TransportMode::ServerToServerCollection],
                operationTypes: [ProviderOperationType::Initiate, ProviderOperationType::StatusQuery, ProviderOperationType::WebhookVerify],
                settlementSemantics: [SettlementSemantics::Delayed],
                executionModes: [ExecutionMode::Direct],
            ),
            countryCodes: ['TZ'],
            meta: ['status' => 'active', 'docs_url' => 'https://docs.clickpesa.com/'],
        );
    }
}
