<?php

declare(strict_types=1);

namespace GouveaTech\Http\Examples\Web;

/** Synthetic in-memory data for the standalone HTTP demonstration. */
final class ProductCatalog
{
    /** @var array<int, array{id: int, name: string, price_cents: int}> */
    private array $products = [
        1 => ['id' => 1, 'name' => 'Resin sample', 'price_cents' => 1250],
        2 => ['id' => 2, 'name' => 'Modeling wax', 'price_cents' => 800],
    ];

    private int $nextId = 3;

    /** @return array{id: int, name: string, price_cents: int}|null */
    public function find(int $id): ?array
    {
        return $this->products[$id] ?? null;
    }

    /** @return array{id: int, name: string, price_cents: int} */
    public function create(string $name, int $priceCents): array
    {
        $product = ['id' => $this->nextId++, 'name' => $name, 'price_cents' => $priceCents];
        $this->products[$product['id']] = $product;

        return $product;
    }
}
