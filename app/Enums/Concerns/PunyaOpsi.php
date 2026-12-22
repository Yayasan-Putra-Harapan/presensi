<?php

namespace App\Enums\Concerns;

/**
 * Dipakai enum string-backed yang punya method label().
 * options() dikirim ke frontend sebagai isi <Select>, values() dipakai Rule::in().
 */
trait PunyaOpsi
{
    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
