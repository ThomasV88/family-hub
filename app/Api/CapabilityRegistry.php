<?php

namespace App\Api;

use App\Access\Module;
use App\Api\Capabilities\Finance\FinanceCapabilities;
use App\Api\Capabilities\Health\HealthDocumentCapabilities;
use App\Api\Capabilities\Health\HealthRecordCapabilities;
use App\Api\Capabilities\Meta\MetaCapabilities;
use App\Api\Capabilities\Recipes\RecipesCapabilities;
use App\Api\Capabilities\Shopping\Catalog\ShoppingCatalogCapabilities;
use App\Api\Capabilities\Shopping\ShoppingCapabilities;
use App\Api\Capabilities\Todo\TodoCapabilities;
use App\Api\Capabilities\Wishlist\WishlistCapabilities;

/**
 * All capabilities in a fixed order. A list class is created by the plan that fills it and skipped until then:
 * 17-07 Meta, 17-09 first To-do read, 17-11 To-do, 17-12 Shopping, 17-22 shopping catalog and stores, 17-13 Recipes, 17-14 Wishlist,
 * 17-15 Finance, 17-16 Health records, 17-17 Health documents and AI. Plain data only (no closures),
 * so route:cache can serialise what is built from it.
 */
class CapabilityRegistry
{
    /** @var list<class-string<CapabilityList>> */
    private const LISTS = [
        MetaCapabilities::class,
        TodoCapabilities::class,
        ShoppingCapabilities::class,
        ShoppingCatalogCapabilities::class,
        RecipesCapabilities::class,
        WishlistCapabilities::class,
        FinanceCapabilities::class,
        HealthRecordCapabilities::class,
        HealthDocumentCapabilities::class,
    ];

    /** @return list<Capability> */
    public function all(): array
    {
        $all = [];
        foreach (self::LISTS as $list) {
            if (class_exists($list)) {
                array_push($all, ...$list::all());
            }
        }

        return $all;
    }

    public function find(string $name): ?Capability
    {
        foreach ($this->all() as $capability) {
            if ($capability->name === $name) {
                return $capability;
            }
        }

        return null;
    }

    /** @return list<Capability> */
    public function forModule(Module $module): array
    {
        return array_values(array_filter($this->all(), fn (Capability $c) => $c->module === $module));
    }
}
