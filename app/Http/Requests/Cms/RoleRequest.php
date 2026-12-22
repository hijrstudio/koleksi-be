<?php

namespace App\Http\Requests\Cms;

use App\Services\CmsAccessService;
use App\Support\CmsPermissions;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class RoleRequest extends FormRequest
{
    public const MAX_NAME_LENGTH = 50;

    public function authorize(): bool
    {
        $role = $this->target();

        return $role
            ? $this->user()->can('update', $role)
            : $this->user()->can('create', Role::class);
    }

    /**
     * Rapikan input checklist: buang nilai ganda, lalu centang otomatis "Lihat" bila aksi lain di modul
     * yang sama dicentang (tanpa "Lihat", menu tidak tampil sehingga aksi lainnya tidak berguna).
     */
    protected function prepareForValidation(): void
    {
        $permissions = $this->input('permissions', []);
        $permissions = is_array($permissions) ? array_values(array_unique(array_filter($permissions, 'is_string'))) : $permissions;

        if (is_array($permissions)) {
            $all = CmsPermissions::all();
            foreach ($permissions as $name) {
                $view = Str::before($name, '.').'.view';
                if ($name !== $view && in_array($view, $all, true) && ! in_array($view, $permissions, true)) {
                    $permissions[] = $view;
                }
            }
        }

        $this->merge([
            'name' => Str::squish((string) $this->input('name')),
            'permissions' => $permissions,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:'.self::MAX_NAME_LENGTH,
                'regex:/^[\pL\pN][\pL\pN ._\-]*$/u',
                Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($this->target()),
                function (string $attribute, mixed $value, Closure $fail) {
                    if (Str::lower((string) $value) === CmsPermissions::SUPER_ADMIN) {
                        $fail('Nama grup ini dipakai sistem.');
                    }
                },
            ],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::in(CmsPermissions::all()), $this->assignablePermission()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'Nama grup hanya boleh berisi huruf, angka, spasi, titik, garis bawah, atau tanda hubung.',
            'permissions.required' => 'Centang minimal satu hak akses.',
            'permissions.min' => 'Centang minimal satu hak akses.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama grup', 'permissions' => 'hak akses'];
    }

    public function target(): ?Role
    {
        $role = $this->route('role');

        return $role instanceof Role ? $role : null;
    }

    private function assignablePermission(): Closure
    {
        $assignable = app(CmsAccessService::class)->assignablePermissions($this->user())->all();

        return function (string $attribute, mixed $value, Closure $fail) use ($assignable) {
            if (! in_array($value, $assignable, true)) {
                $fail('Anda tidak bisa memberikan hak akses yang tidak Anda miliki.');
            }
        };
    }
}
