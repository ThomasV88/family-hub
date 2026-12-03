<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\CategoryResource;
use App\Finance\Categories\CategoryWriter;
use App\Http\Requests\Finance\CategoryRequest;
use App\Models\User;

class CreateCategory implements CapabilityHandler
{
    public function __construct(private readonly FinanceView $view, private readonly CategoryWriter $writer) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->view->viewer($user);
        $request = FinanceForm::resolve(CategoryRequest::class, $user, 'POST', 'finance/categories', [], $input);

        return CategoryResource::make($this->writer->create($request->kind(), $request->name()));
    }
}
