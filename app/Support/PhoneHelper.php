<?php

namespace App\Support;

class PhoneHelper
{
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $clean = preg_replace('/[\s\-()]+/', '', trim($raw)) ?? '';
        if ($clean === '') {
            return null;
        }

        if (preg_match('/^\+63(9\d{9})$/', $clean, $m)) {
            return '0'.$m[1];
        }

        if (preg_match('/^63(9\d{9})$/', $clean, $m)) {
            return '0'.$m[1];
        }

        if (preg_match('/^(9\d{9})$/', $clean, $m)) {
            return '0'.$m[1];
        }

        return $clean;
    }

    public static function toTenDigits(?string $phone): string
    {
        $normalized = self::normalize($phone) ?? '';
        if (preg_match('/^0(9\d{9})$/', $normalized, $m)) {
            return $m[1];
        }

        return $normalized;
    }
}
