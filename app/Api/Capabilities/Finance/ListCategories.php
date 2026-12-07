<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\CategoryResource;
use App\Finance\Queries\CategoryQuery;
use App\Models\User;

class ListCategories implements CapabilityHandler
{
    public function __construct(private readonly FinanceView $view, private readonly CategoryQuery $categories) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->view->viewer($user);

        return ['data' => $this->categories->all()->map(fn ($c) => CategoryResource::make($c))->values()->all()];
    }
}
