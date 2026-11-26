<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpFoundation\Request;

/** Részleges módosítás (PATCH): az elmaradt mező változatlan, a JSON null törli – ezt a nyers törzsből olvassuk ki. */
final class Fields
{
    /**
     * A törzsben megadott (akár null értékű) mezők nevei.
     *
     * @return list<string>
     */
    public static function present(Request $request): array
    {
        try {
            return array_map('strval', array_keys($request->toArray()));
        } catch (\Throwable) {
            return [];
        }
    }

    public static function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }
}
