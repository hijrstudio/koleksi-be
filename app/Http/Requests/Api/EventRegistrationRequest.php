<?php

namespace App\Http\Requests\Api;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Services\EventRegistrationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pendaftaran kegiatan oleh member (dirinya & keluarga). Harga tidak diterima dari website. */
class EventRegistrationRequest extends FormRequest
{
    private ?Event $event = null;

    public function authorize(): bool
    {
        return true; // auth:sanctum + member
    }

    public function event(): Event
    {
        return $this->event ??= Event::query()->visible()->where('slug', (string) $this->route('slug'))->firstOrFail();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => preg_replace('/[\s\-().]/', '', $this->input('phone'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:/^\+?\d{9,15}$/'],
            'participants' => ['required', 'array', 'list', 'min:1', 'max:'.EventRegistrationService::MAX_PARTICIPANTS],
            'participants.*.name' => ['required', 'string', 'max:120'],
            'participants.*.age' => ['nullable', 'integer', 'min:0', 'max:120'],   // kosong = dewasa
            'participants.*.shirt_size' => $this->event()->shirt_size_enabled
                ? ['required', Rule::in(EventParticipant::SHIRT_SIZES)]
                : ['nullable'],
        ];
    }

    public function attributes(): array
    {
        return [
            'phone' => 'nomor HP',
            'participants' => 'peserta',
            'participants.*.name' => 'nama peserta',
            'participants.*.age' => 'usia',
            'participants.*.shirt_size' => 'ukuran kaos',
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Nomor HP tidak valid.'];
    }
}
