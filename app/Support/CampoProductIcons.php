<?php

namespace App\Support;

use Illuminate\Support\Str;

final class CampoProductIcons
{
    public const DIRECTORY = 'assets/campo-icons/1.1.0';

    public static function items(): array
    {
        static $items;

        return $items ??= array_column(json_decode(file_get_contents(public_path(self::DIRECTORY.'/catalogo.json')), true, flags: JSON_THROW_ON_ERROR)['items'], null, 'id');
    }

    public static function valid(?string $key): bool
    {
        return $key !== null && isset(self::items()[$key]);
    }

    public static function resolve(?string ...$keys): string
    {
        foreach ($keys as $key) {
            if (self::valid($key) && is_file(public_path(self::DIRECTORY.'/svg/'.$key.'.svg'))) {
                return $key;
            }
        }

        return 'produto';
    }

    public static function url(?string ...$keys): string
    {
        return asset(self::DIRECTORY.'/svg/'.self::resolve(...$keys).'.svg');
    }

    /** Cosmetic fallback only. Never infer a catalog or tax link from a name. */
    public static function names(): array
    {
        static $names;
        if ($names === null) {
            $names = [];
            foreach (self::items() as $key => $item) {
                foreach ([$item['name'], ...$item['aliases']] as $name) {
                    $label = Str::lower(Str::ascii(trim($name)));
                    $names[$label] = isset($names[$label]) && $names[$label] !== $key ? 'produto' : $key;
                }
            }
        }

        return $names;
    }

    public static function byName(?string $name): ?string
    {
        return self::names()[Str::lower(Str::ascii(trim((string) $name)))] ?? null;
    }

    public static function options(string $search): array
    {
        $needle = Str::lower(Str::ascii($search));

        return collect(self::items())->filter(fn ($item) => str_contains(Str::lower(Str::ascii(implode(' ', [$item['id'], $item['name'], ...$item['aliases']]))), $needle))
            ->take(50)->mapWithKeys(fn ($item) => [$item['id'] => $item['name']])->all();
    }
}
