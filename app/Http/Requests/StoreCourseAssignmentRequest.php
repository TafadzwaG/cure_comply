<?php

namespace App\Http\Requests;

/**
 * Creating assignments accepts one employee (assigned_to_user_id), many
 * employees (assigned_to_user_ids) and/or whole departments (department_ids).
 */
class StoreCourseAssignmentRequest extends CourseAssignmentRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
            'course_id' => ['required', 'integer'],
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'assigned_to_user_ids' => ['nullable', 'array', 'max:1000', 'required_without_all:assigned_to_user_id,department_ids'],
            'assigned_to_user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'department_ids' => ['nullable', 'array', 'max:200'],
            'department_ids.*' => ['integer', 'distinct', 'exists:departments,id'],
            'due_date' => ['nullable', 'date'],
            'status' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'assigned_to_user_ids.required_without_all' => 'Select at least one employee or department.',
        ];
    }
}
