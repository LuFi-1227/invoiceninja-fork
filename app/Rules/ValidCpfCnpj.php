<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidCpfCnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) && ! is_numeric($value)) {
            $fail('O CPF/CNPJ informado é inválido.');

            return;
        }

        if (! self::isValid((string) $value)) {
            $fail('O CPF/CNPJ informado é inválido. Verifique os dígitos e tente novamente.');
        }
    }

    public static function isValid(string $value): bool
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';

        if (strlen($digits) === 11) {
            return self::isValidCpf($digits);
        }

        if (strlen($digits) === 14) {
            return self::isValidCnpj($digits);
        }

        return false;
    }

    private static function isValidCpf(string $cpf): bool
    {
        if (preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($c = 0; $c < $t; $c++) {
                $sum += (int) $cpf[$c] * (($t + 1) - $c);
            }
            $digit = ((10 * $sum) % 11) % 10;
            if ((int) $cpf[$t] !== $digit) {
                return false;
            }
        }

        return true;
    }

    private static function isValidCnpj(string $cnpj): bool
    {
        if (preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }

        $weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        $sum1 = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum1 += (int) $cnpj[$i] * $weights1[$i];
        }
        $rem1 = $sum1 % 11;
        $digit1 = $rem1 < 2 ? 0 : 11 - $rem1;

        if ((int) $cnpj[12] !== $digit1) {
            return false;
        }

        $sum2 = 0;
        for ($i = 0; $i < 13; $i++) {
            $sum2 += (int) $cnpj[$i] * $weights2[$i];
        }
        $rem2 = $sum2 % 11;
        $digit2 = $rem2 < 2 ? 0 : 11 - $rem2;

        return (int) $cnpj[13] === $digit2;
    }
}
