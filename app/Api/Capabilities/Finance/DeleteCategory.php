<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Finance\Categories\CategoryWriter;
use App\Http\Requests\Finance\CategoryRequest;
use App\Models\User;

/** Deleting a category moves its transactions, budgets and recurring payments to `move_to` (same kind), as on the web. */
class DeleteCategory implements CapabilityHandler
{
    public function __construct(private readonly FinanceView $view, private readonly CategoryWriter $writer) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->view->viewer($user);
        $request = FinanceForm::resolve(CategoryRequest::class, $user, 'DELETE', 'finance/categories/{category}', ['category' => (string) $input['category']], $input);
        $this->writer->delete($request->category(), $request->target());

        return [];
    }
}
