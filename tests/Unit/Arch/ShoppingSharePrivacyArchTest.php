<?php

// The public side of a shopping link (issue 31) is a sealed box: it may not reach the signed-in user, the session, the
// owner's payload and access classes, or any other module.
arch('the public shared-link side is blind to users, sessions and other modules')
    ->expect([
        'App\Http\Controllers\Shopping\Shared',
        'App\Shopping\Share\SharedShopping',
        'App\Shopping\Share\SharedListPayload',
        'App\Http\Middleware\HandleSharedLinkInertiaRequests',
        'App\Http\Middleware\SetSharedLinkLocale',
    ])
    ->not->toUse([
        'Illuminate\Support\Facades\Auth',
        'Illuminate\Support\Facades\Session',
        'Illuminate\Support\Facades\Log',
        'App\Models\User',
        'App\Shopping\Queries\ListPayload',
        'App\Shopping\ShoppingAccess',
        'App\Access\AccessGate',
        'App\Models\ShoppingListMember',
        'App\Models\PushSubscription',
        'App\Models\Invitation',
        'App\Models\AuditEntry',
        'App\Medical',
        'App\Finance',
        'App\Wishlist',
        'App\Recipes',
        'App\Tasks',
        'App\Profile',
        'App\Help',
        'App\Models\Task',
        'App\Models\Wish',
        'App\Models\WishlistGroup',
        'App\Models\Recipe',
        'App\Models\FinanceAccount',
        'App\Models\FinanceTransaction',
        'App\Models\MedicalSubject',
        'App\Models\MedicalDocument',
    ]);

// The link model and its token hash stay in the share code, the owner's payload and the factories.
arch('the share link model is used only by the share code')
    ->expect('App\Models\ShoppingShareLink')
    ->toOnlyBeUsedIn([
        'App\Shopping\Share',
        'App\Http\Controllers\Shopping',
        'App\Models',
        'App\Shopping\Queries\ListPayload',
        'App\Shopping\ListStateService',
        'Database\Factories',
        'Tests',
    ]);
