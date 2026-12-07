<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin' && $this->user()?->is_active;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $receipt = is_string($this->input('creation_token')) && Str::isUuid($this->input('creation_token')) ? DB::table('account_creation_receipts')
            ->where('id', $this->input('creation_token'))->where('admin_id', $this->user()->id)->first() : null;
        $emailRule = Rule::unique(User::class);
        if ($receipt) {
            $emailRule->ignore($receipt->user_id);
        }

        return [
            'creation_token' => ['nullable', 'uuid'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', $emailRule],
            'role' => ['required', Rule::in(array_diff(array_keys(User::ROLE_LABELS), ['seeker']))],
            'account_status' => ['required', Rule::in(['active', 'pending'])],
            'student_id' => ['nullable', 'required_if:role,helper', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-\/]*$/'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'password_confirmation' => ['required'],
        ];
    }

    public function messages(): array
    {
        return [
            'role.required' => 'Choose a role for this account.',
            'student_id.required_if' => "Enter the Helper's Student ID.",
            'student_id.regex' => 'Use letters, numbers, spaces, dashes or slashes for the Student ID.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            // Only Helpers have a Student ID; a value left in the hidden field for other roles is dropped.
            'student_id' => $this->input('role') === 'helper' ? $this->input('student_id') : null,
        ]);
    }
}
