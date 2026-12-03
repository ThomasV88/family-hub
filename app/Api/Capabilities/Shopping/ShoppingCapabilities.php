<?php

namespace App\Api\Capabilities\Shopping;

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\Capability;
use App\Api\CapabilityList;
use App\Api\Resources\Shopping\ItemResource;
use App\Api\Resources\Shopping\ListResource;

/**
 * Shopping lists and items (plan 17-12). Share links, the public shared list, list e-mail and catalog/store images are not
 * capabilities (see app/Api/Parity/shopping.php). Input rules mirror the web FormRequests.
 */
final class ShoppingCapabilities implements CapabilityList
{
    /** @return list<Capability> */
    public static function all(): array
    {
        $listName = ['required', 'string', 'max:'.(int) config('shopping.name_max.list')];
        $noteMax = (int) config('shopping.name_max.note');
        $itemNameMax = (int) config('shopping.name_max.catalog');
        $membersMax = (int) config('shopping.members_per_role');
        $quantity = fn (bool $nullable): array => [
            $nullable ? 'nullable' : 'required', 'bail', 'regex:/^\d{1,3}([.,]\d{1,2})?$/',
        ];
        $listAudit = ['list' => 'record'];
        $itemAudit = ['list' => 'record', 'item' => 'record'];

        return [
            new Capability(
                name: 'shopping_list_lists',
                module: Module::Shopping,
                method: 'GET',
                uri: 'shopping/lists',
                scopes: ['shopping:read'],
                level: AccessLevel::View,
                handler: ListLists::class,
                description: 'List the shopping lists the holder takes part in: tab open (default) or archive (finished lists, paged with page, same as the web).',
                rules: ['tab' => ['sometimes', 'string', 'in:open,archive'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']],
                resource: ListResource::class,
                covers: ['shopping.index'],
                readOnly: true,
            ),
            new Capability(
                name: 'shopping_get_list',
                module: Module::Shopping,
                method: 'GET',
                uri: 'shopping/lists/{list}',
                scopes: ['shopping:read'],
                level: AccessLevel::View,
                handler: GetList::class,
                description: 'Read one shopping list with its items, people and abilities. A list the holder cannot see answers 404.',
                params: ['list' => 'int'],
                resource: ListResource::class,
                covers: ['shopping.lists.show'],
                readOnly: true,
                auditIds: $listAudit,
            ),
            new Capability(
                name: 'shopping_create_list',
                module: Module::Shopping,
                method: 'POST',
                uri: 'shopping/lists',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: CreateList::class,
                description: 'Create a shopping list (name, optional store_id and responsible_id; the holder is responsible by default).',
                rules: ['name' => $listName, 'store_id' => ['nullable', 'integer'], 'responsible_id' => ['nullable', 'integer']],
                resource: ListResource::class,
                covers: ['shopping.lists.store'],
                successStatus: 201,
            ),
            new Capability(
                name: 'shopping_update_list',
                module: Module::Shopping,
                method: 'PATCH',
                uri: 'shopping/lists/{list}',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: UpdateList::class,
                description: 'Change list settings; only the sent keys change: name, store_id, responsible_id, contributor_ids, viewer_ids, remind_at (local time, Y-m-dTH:i, in the future).',
                rules: [
                    'name' => ['sometimes', ...$listName],
                    'store_id' => ['sometimes', 'nullable', 'integer'],
                    'responsible_id' => ['sometimes', 'nullable', 'integer'],
                    'contributor_ids' => ['sometimes', 'array', 'max:'.$membersMax],
                    'contributor_ids.*' => ['integer'],
                    'viewer_ids' => ['sometimes', 'array', 'max:'.$membersMax],
                    'viewer_ids.*' => ['integer'],
                    'remind_at' => ['sometimes', 'nullable', 'date_format:'.UpdateList::REMIND_FORMAT],
                ],
                params: ['list' => 'int'],
                resource: ListResource::class,
                covers: ['shopping.lists.update'],
                auditIds: $listAudit,
            ),
            new Capability(
                name: 'shopping_delete_list',
                module: Module::Shopping,
                method: 'DELETE',
                uri: 'shopping/lists/{list}',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: DeleteList::class,
                description: 'Delete an open shopping list. Needs the delete grant on the token.',
                params: ['list' => 'int'],
                covers: ['shopping.lists.destroy'],
                destructive: true,
                successStatus: 204,
                auditIds: $listAudit,
            ),
            new Capability(
                name: 'shopping_lock_list',
                module: Module::Shopping,
                method: 'POST',
                uri: 'shopping/lists/{list}/lock',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: LockList::class,
                description: 'Lock a list for shopping (locked true) or unlock it (locked false). Only the responsible person.',
                rules: ['locked' => ['required', 'boolean']],
                params: ['list' => 'int'],
                resource: ListResource::class,
                covers: ['shopping.lists.lock'],
                auditIds: $listAudit,
            ),
            new Capability(
                name: 'shopping_finish_list',
                module: Module::Shopping,
                method: 'POST',
                uri: 'shopping/lists/{list}/finish',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: FinishList::class,
                description: 'Finish a locked list once every item is resolved; optional carry_name starts a new list with the unavailable items.',
                rules: ['carry_name' => ['nullable', 'string', 'max:'.(int) config('shopping.name_max.list')]],
                params: ['list' => 'int'],
                resource: ListResource::class,
                covers: ['shopping.lists.finish'],
                auditIds: $listAudit,
            ),
            new Capability(
                name: 'shopping_copy_list',
                module: Module::Shopping,
                method: 'POST',
                uri: 'shopping/lists/{list}/copy',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: CopyList::class,
                description: 'Copy a list into a new open list: name, and keep (true keeps the people of the source list).',
                rules: ['name' => $listName, 'keep' => ['required', 'boolean']],
                params: ['list' => 'int'],
                resource: ListResource::class,
                covers: ['shopping.lists.copy'],
                successStatus: 201,
                auditIds: $listAudit,
            ),
            new Capability(
                name: 'shopping_add_items',
                module: Module::Shopping,
                method: 'POST',
                uri: 'shopping/lists/{list}/items',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: AddItems::class,
                description: 'Add items to an open list. items[] holds catalog_item_id or name, quantity, unit_id, note, save_to_catalog. Answers how many were added and which names were merged.',
                rules: [
                    'items' => ['required', 'array', 'min:1', 'max:'.(int) config('shopping.items_per_add_request')],
                    'items.*' => ['array'],
                    'items.*.catalog_item_id' => ['nullable', 'integer'],
                    'items.*.name' => ['nullable', 'string', 'max:'.$itemNameMax],
                    'items.*.quantity' => $quantity(true),
                    'items.*.unit_id' => ['nullable', 'integer'],
                    'items.*.note' => ['nullable', 'string', 'max:'.$noteMax],
                    'items.*.save_to_catalog' => ['nullable', 'boolean'],
                ],
                params: ['list' => 'int'],
                covers: ['shopping.items.store'],
                auditIds: $listAudit,
            ),
            new Capability(
                name: 'shopping_update_item',
                module: Module::Shopping,
                method: 'PATCH',
                uri: 'shopping/lists/{list}/items/{item}',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: UpdateItem::class,
                description: 'Change an item on an open list; only the sent keys change: name, quantity, unit_id, note.',
                rules: [
                    'name' => ['sometimes', 'required', 'string', 'max:'.$itemNameMax],
                    'quantity' => ['sometimes', ...$quantity(false)],
                    'unit_id' => ['sometimes', 'nullable', 'integer'],
                    'note' => ['sometimes', 'nullable', 'string', 'max:'.$noteMax],
                ],
                params: ['list' => 'int', 'item' => 'int'],
                resource: ItemResource::class,
                covers: ['shopping.items.update'],
                auditIds: $itemAudit,
            ),
            new Capability(
                name: 'shopping_set_item_state',
                module: Module::Shopping,
                method: 'POST',
                uri: 'shopping/lists/{list}/items/{item}/state',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: SetItemState::class,
                description: 'Mark an item while shopping: state pending, bought or unavailable. The list must be locked; only the responsible person.',
                rules: ['state' => ['required', 'string', 'in:pending,bought,unavailable']],
                params: ['list' => 'int', 'item' => 'int'],
                resource: ItemResource::class,
                covers: ['shopping.items.state'],
                auditIds: $itemAudit,
            ),
            new Capability(
                name: 'shopping_delete_item',
                module: Module::Shopping,
                method: 'DELETE',
                uri: 'shopping/lists/{list}/items/{item}',
                scopes: ['shopping:write'],
                level: AccessLevel::Edit,
                handler: DeleteItem::class,
                description: 'Remove an item from an open list. Needs the delete grant on the token.',
                params: ['list' => 'int', 'item' => 'int'],
                covers: ['shopping.items.destroy'],
                destructive: true,
                successStatus: 204,
                auditIds: $itemAudit,
            ),
        ];
    }
}
