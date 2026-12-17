<?php

return [
    'accepted' => 'Нужно согласие в поле «:attribute».',
    'after' => 'Поле «:attribute» — дата позже :date.',
    'after_or_equal' => 'Поле «:attribute» — дата не раньше :date.',
    'array' => 'Поле «:attribute» должно быть списком.',
    'date' => 'Поле «:attribute» — некорректная дата.',
    'date_format' => 'Поле «:attribute» — формат даты :format.',
    'distinct' => 'В поле «:attribute» есть повторяющиеся значения.',
    'exists' => 'Выбрано неверное значение в поле «:attribute».',
    'gte' => [
        'numeric' => 'Поле «:attribute» — не меньше :value.',
        'string' => 'Поле «:attribute» — не меньше :value симв.',
        'array' => 'Поле «:attribute» — не меньше :value эл.',
    ],
    'in' => 'Выбрано неверное значение в поле «:attribute».',
    'integer' => 'Поле «:attribute» должно быть целым числом.',
    'lte' => [
        'numeric' => 'Поле «:attribute» — не больше :value.',
        'string' => 'Поле «:attribute» — не больше :value симв.',
        'array' => 'Поле «:attribute» — не больше :value эл.',
    ],
    'max' => [
        'numeric' => 'Поле «:attribute» — не больше :max.',
        'string' => 'Поле «:attribute» — не длиннее :max симв.',
        'array' => 'Поле «:attribute» — не больше :max эл.',
    ],
    'min' => [
        'numeric' => 'Поле «:attribute» — не меньше :min.',
        'string' => 'Поле «:attribute» — не короче :min симв.',
        'array' => 'Поле «:attribute» — не меньше :min эл.',
    ],
    'numeric' => 'Поле «:attribute» должно быть числом.',
    'regex' => 'Поле «:attribute» заполнено в неверном формате.',
    'required' => 'Заполните поле «:attribute».',
    'required_if' => 'Заполните поле «:attribute».',
    'string' => 'Поле «:attribute» должно быть текстом.',
    'unique' => 'Такое значение в поле «:attribute» уже есть.',

    // Названия полей в сообщениях: их видят покупатель (ответ 422 формы сайта) и сотрудники.
    // Формы админки берут названия из подписей своих полей.
    'attributes' => [
        'type' => 'тип заявки',
        'name' => 'имя',
        'phone' => 'телефон',
        'comment' => 'комментарий',
        'unit_code' => 'помещение',
        'layout' => 'планировка',
        'floor' => 'этаж',
        'visit_at' => 'время показа',
        'page' => 'страница',
        'referrer' => 'источник перехода',
        'utm_source' => 'метка utm_source',
        'utm_medium' => 'метка utm_medium',
        'utm_campaign' => 'метка utm_campaign',
        'utm_content' => 'метка utm_content',
        'utm_term' => 'метка utm_term',
        'ym_uid' => 'идентификатор Яндекс Метрики',
        'ga_cid' => 'идентификатор Google Analytics',
        'consent' => 'согласие на обработку данных',
        'code' => 'код',
    ],

    'values' => [
        'visit_at' => ['today' => 'сегодняшнего дня'],
    ],
];
