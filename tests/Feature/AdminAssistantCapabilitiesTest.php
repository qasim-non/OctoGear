<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAssistantCapabilitiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_capabilities_require_an_authenticated_admin_with_assistant_access(): void
    {
        $this->getJson('/api/admin/ai/capabilities')->assertUnauthorized();

        $this->actingAs(Admin::factory()->create([
            'assigned_role' => AdminRole::Developer,
        ]), 'admin')->getJson('/api/admin/ai/capabilities')->assertForbidden();
    }

    public function test_manager_sees_only_the_tools_allowed_by_their_role(): void
    {
        $this->actingAs(Admin::factory()->create([
            'assigned_role' => AdminRole::Manager,
        ]), 'admin')
            ->getJson('/api/admin/ai/capabilities')
            ->assertOk()
            ->assertJsonCount(2, 'data.tools')
            ->assertJsonPath('data.tools.0.name', 'get_order_details')
            ->assertJsonPath('data.tools.1.name', 'get_today_sales_statistics');
    }
}
