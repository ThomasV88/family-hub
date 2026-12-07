<?php

namespace App\Api\Capabilities\Todo;

use App\Rules\HasTodoAccess;
use App\Tasks\TaskRecurrence;
use App\Tasks\TaskStatus;
use App\Tasks\TaskVisibility;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The create/update input of a task: the same rules as the web StoreTaskRequest / UpdateTaskRequest. The runner applies
 * rules() (field rules), the handler then calls check() for the cross-field rules the web request has in after().
 */
final class TaskInput
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::enum(TaskStatus::class)],
            'assignee_id' => ['nullable', 'integer', new HasTodoAccess],
            'visibility' => ['sometimes', Rule::enum(TaskVisibility::class)],
            'member_ids' => ['exclude_unless:visibility,selected', 'required', 'array', 'min:1'],
            'member_ids.*' => ['integer', new HasTodoAccess],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'remind_before_minutes' => ['nullable', 'integer', Rule::in([0, 15, 60, 1440])],
            'recurrence' => ['nullable', 'array'],
            'recurrence_mode' => ['required_with:recurrence', 'nullable', Rule::in(['schedule', 'completion'])],
        ];
    }

    /**
     * Cross-field rules (due time and reminder need a date, a repeat needs a date and a valid pattern).
     *
     * @param  array<string, mixed>  $input  validated input
     * @return array<string, mixed> the input, with numeric recurrence strings turned into integers
     *
     * @throws ValidationException
     */
    public static function check(array $input): array
    {
        $recurrence = $input['recurrence'] ?? null;
        if (is_array($recurrence)) {
            foreach (['interval', 'monthDay'] as $key) {
                if (isset($recurrence[$key]) && is_string($recurrence[$key]) && ctype_digit($recurrence[$key])) {
                    $recurrence[$key] = (int) $recurrence[$key];
                }
            }
            $input['recurrence'] = $recurrence;
        }

        $noDate = blank($input['due_date'] ?? null);
        $remind = $input['remind_before_minutes'] ?? null;
        $rules = [];
        if ($noDate) {
            // Prohibited rules only fail on a non-empty value, as in the web request.
            $rules['due_time'] = ['prohibited'];
            if ($remind !== null) {
                $rules['remind_before_minutes'] = ['prohibited'];
            }
            if (is_array($recurrence)) {
                $rules['recurrence'] = [fn ($a, $v, $fail) => $fail('A repeat needs a due date.')];
            }
        } else {
            if ($remind !== null && in_array((int) $remind, [15, 60], true) && blank($input['due_time'] ?? null)) {
                $rules['remind_before_minutes'] = [fn ($a, $v, $fail) => $fail('This reminder needs a due time.')];
            }
            if (is_array($recurrence)) {
                $rules['recurrence'] = [function ($a, $v, $fail) use ($input) {
                    $interval = $v['interval'] ?? 1;
                    if (! is_int($interval) || $interval < 1 || $interval > 99) {
                        $fail('The interval must be 1 to 99.');

                        return;
                    }
                    if (($v['kind'] ?? null) === 'weekly' && empty($v['weekdays'])) {
                        $fail('A weekly repeat needs weekdays.');

                        return;
                    }
                    try {
                        TaskRecurrence::pattern($v, (string) $input['due_date']);
                    } catch (InvalidArgumentException) {
                        $fail('The repeat pattern is invalid.');
                    }
                }];
            }
        }

        if ($rules !== []) {
            Validator::make($input, $rules)->validate();
        }

        return $input;
    }
}
