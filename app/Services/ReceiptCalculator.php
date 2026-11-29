<?php

namespace App\Services;

use App\Support\Exact;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

class ReceiptCalculator
{
    /** @param list<array<string,mixed>> $lines @return array<string,mixed> */
    public function calculate(array $lines, string $transport, string $labor): array
    {
        if (! array_is_list($lines) || count($lines) < 1 || count($lines) > 100) {
            throw new InvalidArgumentException('inventory.line_limit');
        }
        $transport4 = Exact::parse($transport, 2, Exact::MONEY_MAX) * 100;
        $labor4 = Exact::parse($labor, 2, Exact::MONEY_MAX) * 100;
        $weights = [];
        $purchaseTotal = 0;
        foreach ($lines as $index => $line) {
            try {
                $quantity = Exact::quantity($line['quantity'], $line['unit']);
            } catch (InvalidArgumentException|OverflowException $error) {
                throw ValidationException::withMessages(["lines.$index.quantity" => $error->getMessage()]);
            }
            try {
                $cost = Exact::parse($line['unit_purchase_cost'], 4, Exact::COST_MAX);
            } catch (InvalidArgumentException|OverflowException $error) {
                throw ValidationException::withMessages(["lines.$index.unit_purchase_cost" => $error->getMessage()]);
            }
            if ($cost === 0 && ! ($line['zero_cost_acknowledged'] ?? false)) {
                throw ValidationException::withMessages(["lines.$index.zero_cost_acknowledged" => 'inventory.zero_acknowledgement']);
            }
            $purchase = Exact::rounded($cost, $quantity, 1000, Exact::COST_MAX);
            $purchaseTotal = Exact::add($purchaseTotal, $purchase, Exact::COST_MAX);
            $weights[] = $purchase;
            $lines[$index] = array_replace($line, ['quantity_milli' => $quantity, 'unit_purchase_cost4' => $cost, 'purchase_cost4' => $purchase]);
        }
        $transportShares = Exact::allocate($transport4, $weights);
        $laborShares = Exact::allocate($labor4, $weights);
        $total = Exact::add(Exact::add($purchaseTotal, $transport4, Exact::COST_MAX), $labor4, Exact::COST_MAX);
        foreach ($lines as $index => &$line) {
            $line['transport_cost4'] = $transportShares[$index];
            $line['labor_cost4'] = $laborShares[$index];
            $line['landed_cost4'] = Exact::add(Exact::add($line['purchase_cost4'], $line['transport_cost4'], Exact::COST_MAX), $line['labor_cost4'], Exact::COST_MAX);
            $line['landed_unit_cost4'] = Exact::rounded($line['landed_cost4'], 1000, $line['quantity_milli'], Exact::COST_MAX);
        }
        unset($line);

        return ['lines' => $lines, 'purchase_cost4' => $purchaseTotal, 'transport_cost4' => $transport4, 'labor_cost4' => $labor4, 'landed_cost4' => $total];
    }
}
