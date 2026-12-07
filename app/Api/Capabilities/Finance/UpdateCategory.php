<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\CategoryResource;
use App\Finance\Categories\CategoryWriter;
use App\Finance\Queries\CategoryQuery;
use App\Http\Requests\Finance\CategoryRequest;
use App\Models\User;

class UpdateCategory implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly CategoryWriter $writer,
        private readonly CategoryQuery $categories,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->view->viewer($user);
        $id = (string) $input['category'];
        $request = FinanceForm::resolve(CategoryRequest::class, $user, 'PATCH', 'finance/categories/{category}', ['category' => $id], $input);
        $this->writer->rename($request->category(), $request->name());

        return CategoryResource::make($this->categories->find($id) ?? abort(404));
    }
}
