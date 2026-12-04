<?php

namespace Tests\Feature\Mcp;

use App\Models\IntegrationSetting;
use App\Models\McpToolCall;
use App\Models\User;
use App\Services\Mcp\McpSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class McpEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_bearer_token_advertises_oauth_discovery(): void
    {
        $this->postJson('/api/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [],
        ])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource').'", scope="mcp:read"');
    }

    public function test_modern_discovery_requires_matching_transport_metadata(): void
    {
        Config::set('mcp.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:test', ['mcp:read'], now()->addDay())->plainTextToken;

        $response = $this->withHeaders($this->modernHeaders('server/discover', '2025-06-18'))
            ->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'server/discover',
                'params' => [
                    '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18'],
                ],
            ], $this->modernHeaders('server/discover', '2025-06-18'));

        $response->assertOk();
        $this->assertSame('exotic-crm', $response->json('result._meta')['io.modelcontextprotocol/serverInfo']['name']);
        $this->assertDatabaseHas('mcp_tool_calls', [
            'tool' => 'rpc:server/discover',
            'status' => 'success',
            'user_id' => $user->id,
        ]);
    }

    public function test_unknown_protocol_version_is_rejected_as_unsupported(): void
    {
        Config::set('mcp.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:unsupported', ['mcp:read'], now()->addDay())->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 2,
                'method' => 'server/discover',
                'params' => [
                    '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18'],
                ],
            ], $this->modernHeaders('server/discover', '2024-11-05'))
            ->assertStatus(400)
            ->assertJsonPath('error.code', -32022)
            ->assertJsonPath('error.message', 'Unsupported MCP protocol version "2024-11-05" in the MCP-Protocol-Version header. Supported versions: 2026-07-28, 2025-11-25, 2025-06-18, 2025-03-26.');
    }

    public function test_legacy_initialize_flow_is_isolated_and_wildcard_tokens_are_rejected(): void
    {
        Config::set('mcp.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        $legacyToken = $user->createToken('mcp:legacy', ['mcp:read'], now()->addDay())->plainTextToken;

        $this->withToken($legacyToken)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 2,
                'method' => 'initialize',
                'params' => [],
            ])
            ->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-03-26');

        $this->withToken($legacyToken)
            ->getJson('/api/platforms')
            ->assertForbidden();

        $wildcard = $user->createToken('crm-session', ['*'])->plainTextToken;
        $this->withToken($wildcard)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 3,
                'method' => 'initialize',
                'params' => [],
            ])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource').'", scope="mcp:read"');
    }

    public function test_codex_can_initialize_and_list_tools_with_standard_streamable_http_requests(): void
    {
        Config::set('mcp.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:codex', ['mcp:read'], now()->addDay())->plainTextToken;
        $headers = [
            'Accept' => 'application/json, text/event-stream',
            'Content-Type' => 'application/json',
            'MCP-Protocol-Version' => '2025-06-18',
        ];

        $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 3,
                'method' => 'initialize',
                'params' => [
                    'protocolVersion' => '2025-06-18',
                    'capabilities' => [],
                    'clientInfo' => ['name' => 'codex', 'version' => '0.153.4'],
                ],
            ], $headers)
            ->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-06-18');

        $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'method' => 'notifications/initialized',
            ], $headers)
            ->assertAccepted()
            ->assertNoContent(202);

        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 4,
                'method' => 'tools/list',
                'params' => [],
            ], $headers)
            ->assertOk();

        $this->assertContains('exotic_catalog', collect($response->json('result.tools'))->pluck('name')->all());
    }

    public function test_saved_settings_cannot_remove_supported_protocol_defaults(): void
    {
        IntegrationSetting::query()->create([
            'key' => McpSettingsService::KEY,
            'value' => ['protocol_versions' => ['2024-11-05', '2025-03-26']],
        ]);

        $versions = app(McpSettingsService::class)->settings()['protocol_versions'];

        $this->assertContains('2025-06-18', $versions);
        $this->assertNotContains('2024-11-05', $versions);
    }

    public function test_tools_list_honours_role_and_token_allowlist(): void
    {
        Config::set('mcp.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:limited', ['mcp:read', 'mcp:tool:exotic_catalog'], now()->addDay())->plainTextToken;

        $response = $this->withHeaders($this->modernHeaders('tools/list', '2025-06-18'))
            ->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 4,
                'method' => 'tools/list',
                'params' => [
                    '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18'],
                ],
            ], $this->modernHeaders('tools/list', '2025-06-18'));

        $response->assertOk();
        $names = collect($response->json('result.tools'))->pluck('name')->all();
        $this->assertSame(['exotic_catalog'], $names);
    }

    public function test_expired_token_refusal_is_audited(): void
    {
        Config::set('mcp.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:expired', ['mcp:read'], now()->subMinute())->plainTextToken;

        $this->withHeaders($this->modernHeaders('server/discover', '2025-06-18'))
            ->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 5,
                'method' => 'server/discover',
                'params' => [
                    '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18'],
                ],
            ])
            ->assertUnauthorized();

        $this->assertDatabaseHas('mcp_tool_calls', [
            'tool' => 'rpc:authentication',
            'status' => 'refused',
            'refusal_reason' => 'expired',
        ]);
    }

    public function test_settings_write_creates_a_system_audit_record(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($user);

        $this->putJson('/api/crm/settings/mcp', ['enabled' => true])
            ->assertOk();

        $this->assertDatabaseHas('audit_log', [
            'entity_type' => 'ops_mcp_config',
            'action' => 'mcp_config_update',
        ]);
    }

    public function test_settings_registry_includes_disabled_tools_for_management(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/crm/settings/mcp')->assertOk();
        $sqlTool = collect($response->json('tools'))->firstWhere('name', 'exotic_run_reporting_sql');

        $this->assertNotNull($sqlTool);
        $this->assertFalse($sqlTool['enabled']);
        $this->assertSame('schema', $sqlTool['domain']);
    }

    public function test_revenue_app_is_discoverable_and_previews_its_html(): void
    {
        Config::set('mcp.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($user);

        $tool = collect($this->getJson('/api/crm/settings/mcp')->assertOk()->json('tools'))
            ->firstWhere('name', 'exotic_render_revenue_dashboard');
        $this->assertSame('ui://exotic/revenue-dashboard/v1.html', $tool['ui_resource']);
        $this->assertTrue($tool['enabled']);

        $preview = $this->postJson('/api/crm/settings/mcp/tools/exotic_render_revenue_dashboard/preview', ['arguments' => []])
            ->assertOk()
            ->assertJsonPath('tool', 'exotic_render_revenue_dashboard')
            ->assertJsonPath('pii_scan.clean', true)
            ->assertJsonStructure(['payload' => ['summary', 'trend', 'market_breakdown']]);
        $this->assertStringContainsString('<title>Revenue dashboard</title>', $preview->json('app_html'));
        $this->assertStringContainsString('ui/notifications/tool-result', $preview->json('app_html'));
    }

    public function test_enhanced_capabilities_are_visible_in_the_management_registry_and_default_token(): void
    {
        Config::set('mcp.enabled', true);
        Config::set('mcp.waves.contracts', true);
        Config::set('mcp.waves.knowledge', true);
        Config::set('mcp.waves.diagnostics', true);
        Config::set('mcp.tools.exotic_run_reporting_sql.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($user);

        $registry = $this->getJson('/api/crm/settings/mcp')
            ->assertOk()
            ->assertJsonCount(38, 'tools');
        $knowledge = collect($registry->json('tools'))->firstWhere('name', 'exotic_search_knowledge');
        $this->assertSame('rollout', $knowledge['management_mode']);
        $this->assertTrue($knowledge['scope_required']);
        $audit = collect($registry->json('tools'))->firstWhere('name', 'exotic_subscription_audit_summary');
        $this->assertTrue($audit['scope_required']);

        $minted = $this->postJson('/api/crm/settings/mcp/tokens', ['label' => 'full access'])
            ->assertCreated()
            ->assertJsonCount(34, 'abilities')
            ->assertJsonPath('abilities.0', 'mcp:read');
        $token = $minted->json('token');

        $response = $this->withToken($token)->postJson('/api/mcp', [
            'jsonrpc' => '2.0',
            'id' => 8,
            'method' => 'tools/list',
            'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18']],
        ], $this->modernHeaders('tools/list', '2025-06-18'));

        $response->assertOk()->assertJsonCount(33, 'result.tools');
        $this->assertContains('exotic_search_knowledge', collect($response->json('result.tools'))->pluck('name')->all());
        $this->assertContains('exotic_error_digest_live', collect($response->json('result.tools'))->pluck('name')->all());
    }

    public function test_admin_can_preview_a_sanitised_catalog_payload(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($user);

        $this->postJson('/api/crm/settings/mcp/tools/exotic_catalog/preview', ['arguments' => []])
            ->assertOk()
            ->assertJsonPath('tool', 'exotic_catalog')
            ->assertJsonPath('pii_scan.clean', true)
            ->assertJsonStructure(['payload', 'bytes', 'row_count', 'pii_scan' => ['clean', 'fields_checked']]);
    }

    public function test_activity_exposes_latency_token_and_tool_summary(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:browser', ['mcp:read'], now()->addDay())->accessToken;
        McpToolCall::create([
            'token_id' => $token->id,
            'user_id' => $user->id,
            'tool' => 'exotic_catalog',
            'status' => 'success',
            'row_count' => 2,
            'bytes_out' => 128,
            'latency_ms' => 48,
            'created_at' => now(),
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/crm/settings/mcp/activity')
            ->assertOk()
            ->assertJsonPath('summary.calls_today', 1)
            ->assertJsonPath('summary.p95_latency_ms', 48)
            ->assertJsonPath('rows.0.token_label', 'browser')
            ->assertJsonPath('tool_stats.exotic_catalog.calls_7d', 1);
    }

    public function test_tools_list_result_only_contains_spec_fields(): void
    {
        Config::set('mcp.enabled', true);
        Config::set('mcp.waves.contracts', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:spec', ['mcp:read'], now()->addDay())->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 7,
                'method' => 'tools/list',
                'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18']],
            ], $this->modernHeaders('tools/list', '2025-06-18'))
            ->assertOk();

        $result = $response->json('result');
        $this->assertSame([], array_diff(array_keys($result), ['tools', 'nextCursor', '_meta']));
        $this->assertArrayNotHasKey('resultType', $result);
        $this->assertArrayNotHasKey('row_count', $result);
        $this->assertSame('complete', $result['_meta']['exotic/resultType']);
    }

    public function test_resources_list_result_only_contains_spec_fields(): void
    {
        Config::set('mcp.enabled', true);
        Config::set('mcp.waves.contracts', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:spec', ['mcp:read'], now()->addDay())->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 8,
                'method' => 'resources/list',
                'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18']],
            ], $this->modernHeaders('resources/list', '2025-06-18'))
            ->assertOk();

        $result = $response->json('result');
        $this->assertSame([], array_diff(array_keys($result), ['resources', 'nextCursor', '_meta']));
        $this->assertArrayNotHasKey('resultType', $result);
    }

    public function test_tools_call_result_only_contains_spec_fields_and_still_audits_rows(): void
    {
        Config::set('mcp.enabled', true);
        Config::set('mcp.waves.contracts', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:spec', ['mcp:read'], now()->addDay())->plainTextToken;

        $headers = $this->modernHeaders('tools/call', '2025-06-18') + ['Mcp-Name' => 'exotic_catalog'];
        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 9,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'exotic_catalog',
                    'arguments' => [],
                    '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18'],
                ],
            ], $headers)
            ->assertOk();

        $result = $response->json('result');
        $this->assertSame([], array_diff(array_keys($result), ['content', 'structuredContent', 'isError', '_meta']));
        $this->assertArrayNotHasKey('resultType', $result);
        $this->assertArrayNotHasKey('row_count', $result);
        $this->assertSame('complete', $result['_meta']['exotic/resultType']);
        $this->assertIsInt($result['_meta']['exotic/rowCount']);

        // The audit trail still records the row count now that it lives under _meta.
        $this->assertDatabaseHas('mcp_tool_calls', [
            'tool' => 'exotic_catalog',
            'status' => 'success',
            'row_count' => $result['_meta']['exotic/rowCount'],
        ]);
    }

    public function test_modern_stateless_protocol_requires_matching_per_request_metadata(): void
    {
        Config::set('mcp.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:spec', ['mcp:read'], now()->addDay())->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 10,
                'method' => 'tools/list',
                'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']],
            ], ['Accept' => 'application/json, text/event-stream', 'Content-Type' => 'application/json', 'MCP-Protocol-Version' => '2026-07-28'])
            ->assertOk();

        $this->assertSame('exotic-crm', $response->json('result._meta')['io.modelcontextprotocol/serverInfo']['name']);
    }

    public function test_parameterless_tools_expose_properties_as_a_json_object(): void
    {
        Config::set('mcp.enabled', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:spec', ['mcp:read'], now()->addDay())->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 11,
                'method' => 'tools/list',
                'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18']],
            ], $this->modernHeaders('tools/list', '2025-06-18'))
            ->assertOk();

        // exotic_catalog, exotic_system_vitals and exotic_market_health take no arguments.
        $raw = $response->getContent();
        $this->assertStringNotContainsString('"properties":[]', $raw);
        $this->assertStringContainsString('"properties":{}', $raw);

        foreach ($response->json('result.tools') as $tool) {
            $this->assertIsArray($tool['inputSchema']['properties'], $tool['name'].' decoded to a list, not an object');
        }
    }

    public function test_revenue_tools_advertise_structured_contracts_and_app_template(): void
    {
        Config::set('mcp.enabled', true);
        Config::set('mcp.waves.contracts', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:ui', ['mcp:read'], now()->addDay())->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 12,
                'method' => 'tools/list',
                'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18']],
            ], $this->modernHeaders('tools/list', '2025-06-18'))
            ->assertOk();

        $tools = collect($response->json('result.tools'))->keyBy('name');
        $summary = $tools->get('exotic_revenue_summary');
        $render = $tools->get('exotic_render_revenue_dashboard');

        // Stream reports return window and streams; dashboard reports return the remaining sections.
        $this->assertSame(['window'], $summary['outputSchema']['properties']['data']['required']);
        $this->assertArrayHasKey('streams', $summary['outputSchema']['properties']['data']['properties']);
        $this->assertSame('ui://exotic/revenue-dashboard/v1.html', $render['_meta']['ui']['resourceUri']);
        $this->assertSame(['model', 'app'], $render['_meta']['ui']['visibility']);
        $this->assertSame('ui://exotic/revenue-dashboard/v1.html', $render['_meta']['openai/outputTemplate']);
    }

    public function test_revenue_dashboard_app_resource_can_be_read(): void
    {
        Config::set('mcp.enabled', true);
        Config::set('mcp.waves.contracts', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:ui-resource', ['mcp:read'], now()->addDay())->plainTextToken;

        $headers = $this->modernHeaders('resources/read', '2025-06-18') + ['Mcp-Name' => 'ui://exotic/revenue-dashboard/v1.html'];
        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 13,
                'method' => 'resources/read',
                'params' => [
                    'uri' => 'ui://exotic/revenue-dashboard/v1.html',
                    '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18'],
                ],
            ], $headers)
            ->assertOk();

        $response->assertJsonPath('result.contents.0.mimeType', 'text/html;profile=mcp-app');
        $this->assertStringContainsString('<main class="shell">', $response->json('result.contents.0.text'));
        $this->assertSame([], $response->json('result.contents.0._meta.ui.csp.connectDomains'));
    }

    public function test_2025_11_adapter_serves_the_revenue_dashboard_app_template(): void
    {
        Config::set('mcp.enabled', true);
        Config::set('mcp.waves.contracts', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:ui-resource-2025-11', ['mcp:read'], now()->addDay())->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 131,
                'method' => 'resources/read',
                'params' => [
                    'uri' => 'ui://exotic/revenue-dashboard/v1.html',
                    '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-11-25'],
                ],
            ], [
                'Accept' => 'application/json, text/event-stream',
                'Content-Type' => 'application/json',
                'MCP-Protocol-Version' => '2025-11-25',
            ])
            ->assertOk();

        $response->assertJsonPath('result.contents.0.mimeType', 'text/html;profile=mcp-app');
        $this->assertStringContainsString('<main class="shell">', $response->json('result.contents.0.text'));
        $this->assertSame([], $response->json('result.contents.0._meta.ui.csp.connectDomains'));
    }

    public function test_revenue_dashboard_render_tool_returns_structured_content(): void
    {
        Config::set('mcp.enabled', true);
        Config::set('mcp.waves.contracts', true);
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:ui-call', ['mcp:read'], now()->addDay())->plainTextToken;

        $headers = $this->modernHeaders('tools/call', '2025-06-18') + ['Mcp-Name' => 'exotic_render_revenue_dashboard'];
        $response = $this->withToken($token)
            ->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 14,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'exotic_render_revenue_dashboard',
                    'arguments' => ['window' => '7d'],
                    '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2025-06-18'],
                ],
            ], $headers)
            ->assertOk();

        $response->assertJsonPath('result.structuredContent.data.widget.resource_uri', 'ui://exotic/revenue-dashboard/v1.html');
        $response->assertJsonPath('result.structuredContent.meta.filters.window', '7d');
        $this->assertArrayHasKey('metrics', $response->json('result.structuredContent.data.summary'));
        $this->assertIsArray($response->json('result.structuredContent.data.trend.points'));
        $this->assertIsArray($response->json('result.structuredContent.data.market_breakdown.markets'));
    }

    private function modernHeaders(string $method, string $version): array
    {
        return [
            'Accept' => 'application/json, text/event-stream',
            'Content-Type' => 'application/json',
            'MCP-Protocol-Version' => $version,
            'Mcp-Method' => $method,
        ];
    }
}
