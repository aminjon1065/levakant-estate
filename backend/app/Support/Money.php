<?php

namespace App\Support;

class Money
{
    /** Целые сомони с неразрывным пробелом между тысячами; без суффикса валюты. */
    public static function format(?int $somoni): string
    {
        return $somoni === null ? 'по запросу' : number_format($somoni, 0, '', "\u{00A0}");
    }
}
