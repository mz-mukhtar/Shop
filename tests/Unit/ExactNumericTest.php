<?php

namespace Tests\Unit;

use App\Services\ReceiptCalculator;
use App\Support\Exact;
use App\Support\FifoAllocation;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExactNumericTest extends TestCase
{
    public function test_quantity_money_and_cost_boundaries_are_exact(): void
    {
        $this->assertSame(3000, Exact::quantity('3', 'pcs'));
        $this->assertSame(125, Exact::quantity('0.125', 'kg'));
        $this->assertSame(1_000_000_000, Exact::quantity('1000000', 'pcs'));
        $this->assertSame(1234, Exact::parse('12.34', 2, Exact::MONEY_MAX));
        $this->assertSame(12345, Exact::parse('1.2345', 4, Exact::COST_MAX));
        $this->assertSame('-0.0125', Exact::format(-125, 4));
    }

    public static function invalidQuantities(): array
    {
        return [['1.0', 'pcs'], ['0', 'pcs'], ['-1', 'pcs'], ['1e3', 'kg'], [' 1', 'kg'], ['NaN', 'kg'], ['1,25', 'kg'], ['0.0001', 'kg'], ['1', 'litre'], [1.2, 'kg'], [1, 'pcs'], ['1000001', 'pcs'], ['99999999999999999999', 'kg']];
    }

    #[DataProvider('invalidQuantities')]
    public function test_invalid_quantities_are_rejected(mixed $text, string $unit): void
    {
        $this->expectException(\Exception::class);
        Exact::quantity($text, $unit);
    }

    public function test_multiply_divide_avoids_overflow_and_rounds_half_up(): void
    {
        $this->assertSame([999_999_999_999, 0], Exact::floorDivRem(999_999_999_999, 1_000_000_000, 1_000_000_000));
        $this->assertSame([PHP_INT_MAX - 2, 1], Exact::floorDivRem(PHP_INT_MAX - 1, PHP_INT_MAX - 1, PHP_INT_MAX));
        $this->assertSame(1, Exact::rounded(1, 1, 2));
        $this->assertSame(0, Exact::rounded(1, 1, 3));
        $this->expectException(OverflowException::class);
        Exact::floorDivRem(PHP_INT_MAX, 2, 1);
    }

    public function test_allocations_conserve_values_and_use_stable_ties(): void
    {
        $this->assertSame([34, 33, 33], Exact::allocate(100, [1, 1, 1]));
        $this->assertSame([0, 2, 1], Exact::allocate(3, [0, 1, 1]));
        $this->assertSame([0, 0], Exact::allocate(0, [0, 0]));
        $this->assertSame(999_999_999_999, array_sum(Exact::allocate(999_999_999_999, [333_333_333_333, 333_333_333_333, 333_333_333_333])));
        $this->expectException(InvalidArgumentException::class);
        Exact::allocate(1, [0, 0]);
    }

    public function test_tax_and_cost_bridge_follow_posted_rounding(): void
    {
        $this->assertSame(['net' => 100, 'tax' => 15, 'total' => 115], Exact::tax(100, 1000, 150000, 'added'));
        $this->assertSame(['net' => 100, 'tax' => 15, 'total' => 115], Exact::tax(115, 1000, 150000, 'included'));
        $this->assertSame(['net' => 13, 'tax' => 0, 'total' => 13], Exact::tax(100, 125, 0, 'off'));
        $this->assertSame(['cogs_minor' => 101, 'bridge_cost4' => 50], Exact::postedCost(10050));
    }

    public function test_mixed_unit_receipt_allocates_by_value_and_keeps_components(): void
    {
        $receipt = (new ReceiptCalculator)->calculate([
            ['unit' => 'pcs', 'quantity' => '2', 'unit_purchase_cost' => '10.0000'],
            ['unit' => 'kg', 'quantity' => '0.125', 'unit_purchase_cost' => '80.0000'],
        ], '0.01', '0.02');
        $this->assertSame(300000, $receipt['purchase_cost4']);
        $this->assertSame([67, 33], array_column($receipt['lines'], 'transport_cost4'));
        $this->assertSame([133, 67], array_column($receipt['lines'], 'labor_cost4'));
        $this->assertSame(300300, $receipt['landed_cost4']);
        $this->assertSame([100100, 800800], array_column($receipt['lines'], 'landed_unit_cost4'));
    }

    public function test_fifo_plan_spans_batches_and_exhausts_last_component_residuals(): void
    {
        $batches = [
            ['id' => 1, 'qty_remaining_milli' => 1000, 'purchase_remaining_cost4' => 10001, 'transport_remaining_cost4' => 7, 'labor_remaining_cost4' => 3],
            ['id' => 2, 'qty_remaining_milli' => 500, 'purchase_remaining_cost4' => 20003, 'transport_remaining_cost4' => 11, 'labor_remaining_cost4' => 5],
        ];
        $plan = (new FifoAllocation)->plan($batches, 1500);
        $this->assertSame([1000, 500], array_column($plan, 'quantity_milli'));
        $this->assertSame([10001, 20003], array_column($plan, 'purchase_cost4'));
        $this->assertSame(18, array_sum(array_column($plan, 'transport_cost4')));
        $this->assertSame(8, array_sum(array_column($plan, 'labor_cost4')));
        $this->expectException(InvalidArgumentException::class);
        (new FifoAllocation)->plan($batches, 1501);
    }

    public function test_large_apportionment_and_small_integer_oracle_agree(): void
    {
        for ($i = 1; $i <= 100; $i++) {
            $a = $i * 109;
            $b = 101 - $i;
            $d = $i + 3;
            $this->assertSame([intdiv($a * $b, $d), ($a * $b) % $d], Exact::floorDivRem($a, $b, $d));
        }
        $this->expectException(OverflowException::class);
        Exact::add(PHP_INT_MAX, 1);
    }
}
