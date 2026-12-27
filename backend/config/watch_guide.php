<?php

/*
 * O'yinni O'zbekistonda kim ko'rsatadi.
 *
 * Katta ligalarning huquqi eksklyuziv: ularni o'zimizda ko'rsata olmaymiz,
 * tomoshabin esa bo'sh pleyer oldida qolmasin. Huquqlar mavsum oxirida
 * almashadi — ro'yxat 2026-12-27 da livesoccertv.com, uefa.com va (Superliga)
 * Wikipedia bo'yicha tuzilgan. Premer-ligada rasmiy sayt huquq egasi deb Saran
 * Media'ni yozadi, tomoshabin ochadigan platformani esa aytmaydi.
 * Manbasi yo'q ligani qo'shmang: noto'g'ri manzil bo'sh joydan yomon.
 * `paid`: true — obuna, null — aniqlanmagan (sahifada yozilmaydi).
 */
return [
    'providers' => [
        'zortv' => ['name' => "Zo'r TV", 'url' => 'https://zortv.uz/', 'paid' => null],
        'futboltv' => ['name' => 'Futbol TV', 'url' => 'https://futboltv.uz/', 'paid' => null],
        'salomtv' => ['name' => 'Salom TV', 'url' => 'https://salomtv.uz/', 'paid' => null],
        'setanta' => ['name' => 'Setanta Sports', 'url' => 'https://setantasports.com/', 'paid' => true],
    ],

    // leagues.slug => providers
    'leagues' => [
        'premier-league' => ['setanta', 'salomtv'],
        'la-liga' => ['zortv', 'setanta', 'salomtv'],
        'serie-a' => ['setanta'],
        'ligue-1' => ['setanta'],
        'bundesliga' => ['salomtv'],
        'uefa-champions-league' => ['zortv', 'futboltv', 'salomtv'],
        'uefa-europa-league' => ['zortv', 'salomtv'],
        'uzbekiston-superligasi' => ['futboltv'],
    ],
];
