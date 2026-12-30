<?php

namespace Tests\Unit;

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\AdminAssistantToolService;
use App\Services\AdminOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class AdminAssistantToolServiceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(AdminRole $role): Admin
    {
        $admin = new Admin();
        $admin->setAttribute('assigned_role', $role);
        $admin->setAttribute('status', AdminStatus::Active);
        $admin->setAttribute('must_change_password', false);

        return $admin;
    }

    private function tools(): AdminAssistantToolService
    {
        return new AdminAssistantToolService(Mockery::mock(AdminOrderService::class));
    }

    public function test_tool_declarations_are_limited_to_the_admin_permissions(): void
    {
        $employeeTools = $this->tools()->declarationsFor($this->admin(AdminRole::Employee));
        $managerTools = $this->tools()->declarationsFor($this->admin(AdminRole::Manager));
        $developerTools = $this->tools()->declarationsFor($this->admin(AdminRole::Developer));

        $this->assertSame(
            ['get_order_details'],
            array_map(fn ($tool) => $tool->name, $employeeTools),
        );

        $this->assertEqualsCanonicalizing(
            ['get_order_details', 'get_today_sales_statistics'],
            array_map(fn ($tool) => $tool->name, $managerTools),
        );

        $this->assertSame([], $developerTools);
    }

    public function test_tool_execution_rechecks_permissions_even_if_a_tool_is_requested(): void
    {
        $admin = $this->admin(AdminRole::Developer);
        $tools = $this->tools();

        $orderResult = $tools->execute($admin, 'get_order_details', ['order_id' => 1]);
        $salesResult = $tools->execute($admin, 'get_today_sales_statistics', []);

        $this->assertFalse($orderResult['ok']);
        $this->assertFalse($salesResult['ok']);
    }

    public function test_tool_arguments_reject_unexpected_fields(): void
    {
        $result = $this->tools()->execute(
            $this->admin(AdminRole::Manager),
            'get_order_details',
            ['order_id' => 1, 'employee_id' => 1],
        );

        $this->assertFalse($result['ok']);
        $this->assertSame('The tool arguments are invalid.', $result['error']);
    }

    public function test_today_sales_include_only_payments_currently_marked_paid_today(): void
    {
        $admin = $this->admin(AdminRole::Manager);
        $paidOrder = Order::factory()->create(['customer_id' => User::factory()]);
        $refundedOrder = Order::factory()->create(['customer_id' => User::factory()]);
        $oldPaidOrder = Order::factory()->create(['customer_id' => User::factory()]);

        $paid = Payment::factory()->paid()->create([
            'order_id' => $paidOrder->id,
            'amount' => 12500,
        ]);

        Payment::factory()->create([
            'order_id' => $refundedOrder->id,
            'amount' => 5000,
            'payment_status' => PaymentStatus::Refunded,
        ]);

        $oldPaid = Payment::factory()->paid()->create([
            'order_id' => $oldPaidOrder->id,
            'amount' => 9000,
        ]);

        DB::table('payments')->where('id', $oldPaid->id)->update([
            'updated_at' => now()->subDay(),
        ]);

        $result = $this->tools()->execute($admin, 'get_today_sales_statistics', []);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['paid_payments_count']);
        $this->assertSame(125.0, $result['gross_sales_sar']);
        $this->assertSame('SAR', $result['currency']);
        $this->assertSame(today()->toDateString(), $result['date']);
        $this->assertNotNull($paid->fresh());
    }
}
