<?php

return [
    'stage' => ['reserved' => 'Бронь', 'processing' => 'Оформление', 'won' => 'Продано', 'lost' => 'Отменена'],
    'lead_status' => ['new' => 'Новая', 'in_progress' => 'В работе', 'converted' => 'Стала сделкой', 'lost' => 'Отказ'],
    'source' => ['site' => 'Сайт', 'call' => 'Звонок', 'office' => 'Офис продаж', 'social' => 'Соцсети', 'referral' => 'Рекомендация'],
    'event' => [
        'deal_opened' => 'Бронь создана', 'extended' => 'Бронь продлена', 'processing' => 'Начато оформление', 'won' => 'Продажа завершена',
        'lost' => 'Сделка отменена', 'expired' => 'Бронь истекла', 'withdrawn' => 'Снято с продажи', 'returned' => 'Возвращено в продажу',
        'terminated' => 'Договор расторгнут', 'contract_created' => 'Договор составлен', 'contract_signed' => 'Договор подписан',
        'contract_annulled' => 'Договор аннулирован', 'payment' => 'Оплата', 'refund' => 'Возврат денег', 'reversal' => 'Сторно',
    ],
    'contract_status' => ['draft' => 'Не подписан', 'signed' => 'Подписан', 'annulled' => 'Аннулирован', 'terminated' => 'Расторгнут'],
    'payment_kind' => ['payment' => 'Оплата', 'refund' => 'Возврат', 'reversal' => 'Сторно'],
    'payment_method' => ['bank' => 'Банковский перевод', 'card' => 'Карта', 'cash' => 'Наличные'],
    'schedule_state' => ['paid' => 'Оплачен', 'partial' => 'Оплачен частично', 'waiting' => 'Ожидается', 'overdue' => 'Просрочен'],
];
