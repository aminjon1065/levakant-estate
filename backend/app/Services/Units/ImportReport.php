<?php

namespace App\Services\Units;

final class ImportReport
{
    /** @param list<string> $missing коды квартир, которые есть в базе, но нет в файле */
    public function __construct(
        public int $created = 0,
        public int $updated = 0,
        public int $unchanged = 0,
        public array $missing = [],
        /** @var array<string, array{0: ?string, 1: ?string}> код => [была планировка, стала] */
        public array $layoutChanges = [],
    ) {}
}
