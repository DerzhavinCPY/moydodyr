<?php
/**
 * Initial site settings and display helpers.
 */
defined('ABSPATH') || exit;

function md_theme_default_settings(): array
{
    return [
        'contacts' => [
            'address' => 'г. Ижевск, ул. Ленина, 112',
            'phone' => '+7 (341) 200-77-22',
            'mobile_phone' => '+7 900 200-77-22',
            'email' => 'moidodir@mail.ru',
        ],
        'wash_services' => [
            'express' => 'Экспресс-мойка',
            'standard' => 'Стандартная мойка',
            'complex' => 'Комплексная мойка',
        ],
        'vehicles' => [
            'passenger' => 'Легковой автомобиль',
            'crossover' => 'Кроссовер',
            'suv' => 'Джип',
        ],
        'wash_prices' => [
            'passenger' => ['express' => '300', 'standard' => '900', 'complex' => '1300'],
            'crossover' => ['express' => '500', 'standard' => '1200', 'complex' => '1600'],
            'suv' => ['express' => '800', 'standard' => '1700', 'complex' => '2500'],
        ],
        'repair' => [
            'diagnostics' => ['name' => 'Компьютерная диагностика автомобиля', 'prices' => ['base' => '1500'], 'unit' => ''],
            'oil-change' => ['name' => 'Замена моторного масла и масляного фильтра', 'prices' => ['base' => '1600'], 'unit' => ''],
            'suspension' => ['name' => 'Диагностика подвески', 'prices' => ['base' => '1300'], 'unit' => ''],
            'shock-absorber' => ['name' => 'Замена амортизатора', 'prices' => ['base' => '1900'], 'unit' => 'за 1 шт.'],
            'brake-pads' => ['name' => 'Замена тормозных колодок', 'prices' => ['front' => '2000', 'rear' => '2500'], 'unit' => ''],
            'spark-plugs' => ['name' => 'Замена свечей зажигания', 'prices' => ['base' => '1200'], 'unit' => ''],
            'lamp' => ['name' => 'Замена лампы наружного освещения', 'prices' => ['base' => '350'], 'unit' => 'за 1 шт.'],
            'alignment' => ['name' => 'Сход-развал', 'prices' => ['base' => '3000'], 'unit' => ''],
            'tyres' => ['name' => 'Шиномонтаж', 'prices' => ['base' => '3200'], 'unit' => ''],
        ],
        'cafe' => [
            'espresso' => ['category' => 'Кофе', 'name' => 'Эспрессо', 'portion' => '40', 'unit' => 'мл', 'price' => '110'],
            'americano' => ['category' => 'Кофе', 'name' => 'Американо', 'portion' => '200', 'unit' => 'мл', 'price' => '150'],
            'cappuccino' => ['category' => 'Кофе', 'name' => 'Капучино', 'portion' => '200', 'unit' => 'мл', 'price' => '180'],
            'latte' => ['category' => 'Кофе', 'name' => 'Латте', 'portion' => '200', 'unit' => 'мл', 'price' => '190'],
            'tea' => ['category' => 'Чай', 'name' => 'Чёрный или зелёный', 'portion' => '250', 'unit' => 'мл', 'price' => '90'],
            'chicken-cutlet' => ['category' => 'Вторые блюда', 'name' => 'Куриная котлета с картофельным пюре', 'portion' => '300', 'unit' => 'г', 'price' => '350'],
            'chicken-pasta' => ['category' => 'Вторые блюда', 'name' => 'Паста с курицей и грибами', 'portion' => '280', 'unit' => 'г', 'price' => '360'],
            'beef-buckwheat' => ['category' => 'Вторые блюда', 'name' => 'Говядина с гречкой', 'portion' => '300', 'unit' => 'г', 'price' => '390'],
            'croissant' => ['category' => 'Выпечка', 'name' => 'Круассан классический', 'portion' => '80', 'unit' => 'г', 'price' => '140'],
            'chicken-pie' => ['category' => 'Выпечка', 'name' => 'Пирог с курицей и грибами', 'portion' => '120', 'unit' => 'г', 'price' => '160'],
            'cinnamon-bun' => ['category' => 'Выпечка', 'name' => 'Булочка с корицей', 'portion' => '100', 'unit' => 'г', 'price' => '130'],
            'vanilla-eclair' => ['category' => 'Авторские сладости', 'name' => 'Эклер с ванильным кремом', 'portion' => '90', 'unit' => 'г', 'price' => '210'],
            'cherry-cake' => ['category' => 'Авторские сладости', 'name' => 'Шоколадно-вишнёвое пирожное', 'portion' => '100', 'unit' => 'г', 'price' => '240'],
            'sea-buckthorn-cheesecake' => ['category' => 'Авторские сладости', 'name' => 'Чизкейк с облепихой', 'portion' => '120', 'unit' => 'г', 'price' => '260'],
            'fries' => ['category' => 'Детское меню', 'name' => 'Картофель фри', 'portion' => '100', 'unit' => 'г', 'price' => '150'],
            'nuggets' => ['category' => 'Детское меню', 'name' => 'Куриные наггетсы', 'portion' => '110', 'unit' => 'г', 'price' => '220'],
            'cheese-sticks' => ['category' => 'Детское меню · снеки', 'name' => 'Сырные палочки', 'portion' => '100', 'unit' => 'г', 'price' => '200'],
            'milkshake' => ['category' => 'Детское меню', 'name' => 'Молочный коктейль', 'portion' => '220', 'unit' => 'мл', 'price' => '230'],
            'ice-cream' => ['category' => 'Детское меню', 'name' => 'Мороженое, один шарик', 'portion' => '50', 'unit' => 'г', 'price' => '100'],
            'juice' => ['category' => 'Детское меню', 'name' => 'Сок в ассортименте', 'portion' => '200', 'unit' => 'мл', 'price' => '100'],
        ],
        'gallery' => [],
    ];
}

function md_theme_format_price($amount): string
{
    if (!is_string($amount) && !is_int($amount)) {
        return '';
    }
    $amount = (string) $amount;
    if (!preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]{1,2}))?$/D', $amount, $parts)) {
        return '';
    }
    $whole = preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', ' ', $parts[1]);
    $fraction = isset($parts[2]) ? str_pad($parts[2], 2, '0') : '00';
    return $whole . ($fraction === '00' ? '' : ',' . $fraction) . ' ₽';
}

function md_theme_settings(): array
{
    $defaults = md_theme_default_settings();
    $stored = get_option('md_site_settings', []);
    return md_theme_validate_settings($stored, $defaults)['values'];
}

function md_theme_service_choices($choices): array
{
    return md_theme_settings()['wash_services'];
}
