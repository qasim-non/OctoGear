<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Http\Resources\AdminOrderResource;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Payment;
use Gemini\Data\FunctionDeclaration;
use Gemini\Data\Schema;
use Gemini\Enums\DataType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class AdminAssistantToolService
{
    public function __construct(
        private readonly AdminOrderService $orders,
    ) {}

    /**
     * Expose only tools allowed by the authenticated admin's current permissions.
     */
    public function declarationsFor(Admin $admin): array
    {
        $declarations = [];

        if ($admin->hasPermission('orders.view')) {
            $declarations[] = new FunctionDeclaration(
                name: 'get_order_details',
                description: 'Retrieve the details of one OctoGear order. Use this when an employee asks about a specific order.',
                parametersJsonSchema: [
                    'type' => 'object',
                    'properties' => [
                        'order_id' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'description' => 'The numeric ID of the order.',
                        ],
                    ],
                    'required' => ['order_id'],
                    'additionalProperties' => false,
                ],
            );
        }

        if ($admin->hasPermission('dashboard.view')) {
            $declarations[] = new FunctionDeclaration(
                name: 'get_today_sales_statistics',
                description: 'Retrieve the number of payments marked as paid today and their total in SAR. This tool takes no arguments.',
                parametersJsonSchema: [
                    'type' => 'object',
                    'properties' => new \stdClass(),
                    'additionalProperties' => false,
                ],
            );
        }

        return $declarations;
    }

    /**
     * Return only the capabilities available to this authenticated admin.
     * The frontend uses this for explanation only; Laravel remains authoritative.
     */
    public function capabilitiesFor(Admin $admin): array
    {
        $capabilities = [];

        if ($admin->hasPermission('orders.view')) {
            $capabilities[] = [
                'name' => 'get_order_details',
                'description' => 'Read one order and the details this account is permitted to view.',
            ];
        }

        if ($admin->hasPermission('dashboard.view')) {
            $capabilities[] = [
                'name' => 'get_today_sales_statistics',
                'description' => 'Read today’s paid-payment count and total sales in SAR.',
            ];
        }

        return $capabilities;
    }

    /**
     * Execute a known tool only after re-checking the actor's permission and
     * validating the model-generated arguments.
     */
    public function execute(Admin $admin, string $name, array $arguments): array
    {
        try {
            return match ($name) {
                'get_order_details' => $this->getOrderDetails($admin, $arguments),
                'get_today_sales_statistics' => $this->getTodaySalesStatistics($admin, $arguments),
                default => ['ok' => false, 'error' => 'This tool is not available.'],
            };
        } catch (AuthorizationException) {
            return ['ok' => false, 'error' => 'The authenticated employee is not authorized to use this tool.'];
        } catch (ValidationException) {
            return ['ok' => false, 'error' => 'The tool arguments are invalid.'];
        } catch (ModelNotFoundException) {
            return ['ok' => false, 'error' => 'The requested record was not found.'];
        }
    }

    private function getOrderDetails(Admin $admin, array $arguments): array
    {
        if (! $admin->hasPermission('orders.view')) {
            throw new AuthorizationException();
        }

        $this->assertOnlyArguments($arguments, ['order_id']);

        $validated = Validator::make($arguments, [
            'order_id' => ['required', 'integer', 'min:1'],
        ])->validate();

        $order = $this->orders->show(
            Order::query()->findOrFail((int) $validated['order_id']),
        );

        // Reuse the same resource and payment-field permission checks as the API.
        return [
            'ok' => true,
            'order' => (new AdminOrderResource($order))->resolve(request()),
        ];
    }

    private function getTodaySalesStatistics(Admin $admin, array $arguments): array
    {
        if (! $admin->hasPermission('dashboard.view')) {
            throw new AuthorizationException();
        }

        $this->assertOnlyArguments($arguments, []);

        // PaymentService changes the payment row to "paid" when payment succeeds.
        // Only rows currently marked paid are counted; refunded rows are excluded.
        $payments = Payment::query()
            ->where('payment_status', PaymentStatus::Paid->value)
            ->whereDate('updated_at', today());

        $amountInMinorUnits = (int) (clone $payments)->sum('amount');

        return [
            'ok' => true,
            'date' => today()->toDateString(),
            'currency' => 'SAR',
            'paid_payments_count' => (int) (clone $payments)->count(),
            'gross_sales_sar' => round($amountInMinorUnits / 100, 2),
        ];
    }

    private function assertOnlyArguments(array $arguments, array $allowed): void
    {
        if (array_diff(array_keys($arguments), $allowed) !== []) {
            throw ValidationException::withMessages([
                'arguments' => ['Unexpected tool arguments were supplied.'],
            ]);
        }
    }
}
