<?php

namespace App\Rules;

use App\Support\LianBarangays;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * One of Lian's 19 official barangay names, exactly (LianBarangays::all()). A plain "Poblacion" is refused with its own
 * message: Lian has five Poblacion barangays (Barangay 1 (Pob.) to Barangay 5 (Pob.)), so which one cannot be inferred
 * (2026-12-01: a farmer profile and two staff accounts stored a bare "Poblacion").
 */
final class OfficialBarangay implements ValidationRule
{
    /** @param  string|null  $invalid  the form's own message for a name that is not a Lian barangay (default: validation.in) */
    public function __construct(private readonly ?string $invalid = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;                                 // "required" / "nullable" decide about an empty value
        }
        if (is_string($value) && in_array($value, LianBarangays::all(), true)) {
            return;
        }

        $plain = is_string($value) ? trim((string) preg_replace('/[^a-z]+/', ' ', strtolower($value))) : '';
        if (in_array($plain, ['poblacion', 'pob', 'brgy poblacion', 'barangay poblacion'], true)) {
            $fail(__('farms.errors.poblacion_ambiguous'));

            return;
        }

        $this->invalid !== null ? $fail($this->invalid) : $fail('validation.in')->translate();
    }
}
