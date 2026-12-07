<?php

namespace App\Api\Capabilities\Shopping\Catalog;

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\Capability;
use App\Api\CapabilityList;
use App\Api\Resources\Shopping\CatalogItemResource;
use App\Api\Resources\Shopping\StoreResource;

/**
 * The shared shopping catalog and the stores (plan 17-22), the data behind Settings > Shopping. Units are administrator-only
 * Settings and are only readable here. Input rules mirror CatalogItemRequest and StoreRequest as plain data.
 */
final class ShoppingCatalogCapabilities implements CapabilityList
{
    /** @return list<Capability> */
    public static function all(): array
    {
        $itemRules = [
            'name' => ['required', 'string', 'max:'.(int) config('shopping.name_max.catalog')],
            'default_unit_id' => ['nullable', 'integer', 'exists:shopping_units,id'],
        ];
        $storeRules = ['name' => ['required', 'string', 'max:'.(int) config('shopping.name_max.store')]];

        return [
            new Capability(
                name: 'shopping_list_catalog',
                module: Module::Shopping,
                method: 'GET',
                uri: 'shopping/catalog',
                scopes: ['shopping:read'],
                level: AccessLevel::View,
                handler: ListCatalog::class,
                description: 'List the shared catalog items, the stores and the units (units are read-only reference data). Like the Settings page this needs Shopping edit: a view-only holder gets 404.',
                covers: ['settings.shopping'],
                readOnly: true,
            ),
            new Capability(
                name: 'shopping_create_catalog_item',
                module: Module::Shopping,
                method: 'POST',
                uri: 'shopping/catalog',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: CreateCatalogItem::class,
                description: 'Add a catalog item (name, optional default_unit_id). A duplicate name is refused.',
                rules: $itemRules,
                resource: CatalogItemResource::class,
                covers: ['settings.shopping.catalog.store'],
                successStatus: 201,
            ),
            new Capability(
                name: 'shopping_update_catalog_item',
                module: Module::Shopping,
                method: 'PATCH',
                uri: 'shopping/catalog/{item}',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: UpdateCatalogItem::class,
                description: 'Rename a catalog item and set its default unit (both name and default_unit_id are replaced, as in Settings).',
                rules: $itemRules,
                params: ['item' => 'int'],
                resource: CatalogItemResource::class,
                covers: ['settings.shopping.catalog.update'],
                auditIds: ['item' => 'record'],
            ),
            new Capability(
                name: 'shopping_delete_catalog_item',
                module: Module::Shopping,
                method: 'DELETE',
                uri: 'shopping/catalog/{item}',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: DeleteCatalogItem::class,
                description: 'Delete a catalog item and its picture; list items keep their name and quantity. Needs the delete grant on the token.',
                params: ['item' => 'int'],
                covers: ['settings.shopping.catalog.destroy'],
                destructive: true,
                successStatus: 204,
                auditIds: ['item' => 'record'],
            ),
            new Capability(
                name: 'shopping_create_store',
                module: Module::Shopping,
                method: 'POST',
                uri: 'shopping/stores',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: CreateStore::class,
                description: 'Add a store (name). A duplicate name is refused.',
                rules: $storeRules,
                resource: StoreResource::class,
                covers: ['settings.shopping.stores.store'],
                successStatus: 201,
            ),
            new Capability(
                name: 'shopping_update_store',
                module: Module::Shopping,
                method: 'PATCH',
                uri: 'shopping/stores/{store}',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: UpdateStore::class,
                description: 'Rename a store.',
                rules: $storeRules,
                params: ['store' => 'int'],
                resource: StoreResource::class,
                covers: ['settings.shopping.stores.update'],
                auditIds: ['store' => 'record'],
            ),
            new Capability(
                name: 'shopping_delete_store',
                module: Module::Shopping,
                method: 'DELETE',
                uri: 'shopping/stores/{store}',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: DeleteStore::class,
                description: 'Delete a store; open lists lose their store, finished lists keep the stored name. Needs the delete grant on the token.',
                params: ['store' => 'int'],
                covers: ['settings.shopping.stores.destroy'],
                destructive: true,
                successStatus: 204,
                auditIds: ['store' => 'record'],
            ),
        ];
    }
}
