<?php

namespace App\Support;

class SearchPattern
{
    /**
     * Build a literal "contains" LIKE/ILIKE pattern escaping wildcards.
     */
    public static function contains(string $term): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);

        return '%'.$escaped.'%';
    }
}
