<?php

namespace App\Support;

use InvalidArgumentException;

/** Pure S-01 allocation plan. Caller supplies eligible FIFO-ordered, locked snapshots; no writes. */
class FifoAllocation
{
    /** @param list<array<string,int>> $batches @return list<array<string,int>> */
    public function plan(array $batches, int $requestedMilli): array
    {
        Exact::add(0, $requestedMilli, Exact::QUANTITY_MAX);
        if ($requestedMilli === 0) {
            throw new InvalidArgumentException('inventory.positive_quantity');
        }
        $result = [];
        foreach ($batches as $batch) {
            $remaining = $batch['qty_remaining_milli'];
            Exact::add(0, $remaining, Exact::QUANTITY_MAX);
            if ($remaining === 0) {
                continue;
            }
            $take = min($remaining, $requestedMilli);
            $allocation = ['batch_item_id' => $batch['id'], 'quantity_milli' => $take];
            foreach (['purchase', 'transport', 'labor'] as $component) {
                $value = $batch[$component.'_remaining_cost4'];
                Exact::add(0, $value, Exact::COST_MAX);
                $allocation[$component.'_cost4'] = $take === $remaining ? $value : Exact::rounded($value, $take, $remaining, Exact::COST_MAX);
            }
            $result[] = $allocation;
            $requestedMilli -= $take;
            if ($requestedMilli === 0) {
                return $result;
            }
        }

        throw new InvalidArgumentException('inventory.insufficient_stock');
    }
}
