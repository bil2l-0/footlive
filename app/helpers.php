<?php

if (!function_exists('loc_name')) {
    function loc_name(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        return app()->getLocale() === 'en'
            ? \App\Support\NameTransliterator::toEnglish($name)
            : $name;
    }
}
