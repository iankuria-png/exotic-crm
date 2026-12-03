<?php

namespace App\Billing\Providers\Schemas;

class ClickPesaSchema extends AbstractProviderCredentialSchema
{
    protected function key(): string
    {
        return 'clickpesa';
    }

    protected function providerLabel(): string
    {
        return 'ClickPesa';
    }

    protected function environments(): array
    {
        return ['production'];
    }

    protected function fieldDefinitions(): array
    {
        return [
            self::field('client_id', 'Client ID', 'text', true),
            self::field('api_key', 'API key', 'secret', true, true),
            self::field('checksum_key', 'Checksum key', 'secret', false, true),
        ];
    }
}
