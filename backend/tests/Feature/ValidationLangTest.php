<?php

use Illuminate\Support\Facades\Validator;

it('speaks Russian in validation', function () {
    $v = Validator::make(['name' => '', 'n' => 200], ['name' => 'required', 'n' => 'integer|max:100'], [], ['name' => 'имя', 'n' => 'срок']);
    expect($v->errors()->first('name'))->toBe('Заполните поле «имя».')
        ->and($v->errors()->first('n'))->toBe('Поле «срок» — не больше 100.');
});
