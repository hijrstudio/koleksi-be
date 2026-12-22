<?php

namespace App\Http\Requests\Cms;

use App\Models\User;
use App\Services\CmsAccessService;
use App\Support\CmsPassword;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\Permission\Models\Role;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->target();

        return $target
            ? $this->user()->can('update', $target)
            : $this->user()->can('create', User::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $target = $this->target();

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($target)],
            'role' => ['required', 'integer', Rule::exists('roles', 'id')->where('guard_name', 'web'), $this->assignableRole()],
            'is_active' => ['boolean'],
            'password' => [$target ? 'nullable' : 'required', 'string', 'confirmed', ...CmsPassword::rules()],
        ];
    }

    /**
     * Aturan yang mengikat semua orang, termasuk super-admin:
     *  - tidak mengubah grup / menonaktifkan akun sendiri (cegah terkunci & eskalasi diri)
     *  - super-admin aktif terakhir tetap aktif & tetap super-admin
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $target = $this->target();
            if (! $target || $validator->errors()->isNotEmpty()) {
                return;
            }

            $currentRoleId = $target->roles->first()?->getKey();
            $roleChanged = (int) $this->input('role') !== $currentRoleId;
            $deactivated = ! $this->boolean('is_active');

            if ($this->user()->is($target)) {
                if ($roleChanged) {
                    $validator->errors()->add('role', 'Anda tidak bisa mengubah grup akses akun sendiri.');
                }
                if ($deactivated) {
                    $validator->errors()->add('is_active', 'Anda tidak bisa menonaktifkan akun sendiri.');
                }

                return;
            }

            if (app(CmsAccessService::class)->isLastActiveSuperAdmin($target)) {
                if ($roleChanged) {
                    $validator->errors()->add('role', 'Ini super-admin aktif terakhir: grupnya tidak bisa diganti.');
                }
                if ($deactivated) {
                    $validator->errors()->add('is_active', 'Ini super-admin aktif terakhir: tidak bisa dinonaktifkan.');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama', 'role' => 'grup akses', 'password' => 'kata sandi'];
    }

    public function target(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }

    public function selectedRole(): Role
    {
        return Role::findById((int) $this->validated('role'), 'web');
    }

    private function assignableRole(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $role = Role::query()->where('guard_name', 'web')->find((int) $value);

            if ($role && ! app(CmsAccessService::class)->canAssignRole($this->user(), $role)) {
                $fail('Anda tidak bisa memberikan grup akses ini karena haknya melebihi hak Anda.');
            }
        };
    }
}
