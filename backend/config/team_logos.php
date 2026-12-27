<?php

/*
|--------------------------------------------------------------------------
| Jadval manbasi logo bermaydigan jamoalar
|--------------------------------------------------------------------------
|
| Kalit — jamoaning manbadagi id'si (`teams.external_id` bilan bir xil format).
|
| NEGA QO'LDA RO'YXAT, API EMAS: Wikipedia jadvalida logo umuman yo'q, ESPN esa
| ayrim Osiyo klublariga bermaydi. Nom bo'yicha avtomatik qidiruv esa boshqa
| klubning gerbini qo'yib yuborishi mumkin ("Daejeon" — voleybol jamoasi ham).
| Bu yerdagi har bir rasm ko'z bilan tekshirilgan (TheSportsDB, 2026-12-27).
|
| Faqat jamoada logo BO'LMASA ishlatiladi: manba yoki admin qo'ygani ustun.
|
*/

$badge = 'https://r2.thesportsdb.com/images/media/team/badge/';

return [
    // AFC Champions League (ESPN)
    'espn:7119' => $badge.'8jif3b1747853225.png/small', // Jeonbuk Hyundai Motors
    'espn:131375' => $badge.'bwld2x1755751111.png/small', // Cong An Ha Noi
    'espn:133171' => $badge.'o9z6eq1589558557.png/small', // Daejeon Hana Citizen
    'espn:790' => $badge.'k21gkm1617893374.png/small', // Shabab Al Ahli
    'espn:7123' => $badge.'k0d31l1782687509.png/small', // Pakhtakor
    'espn:7525' => $badge.'kfsec31795880437.png/small', // Esteghlal
    'espn:7530' => $badge.'emqz5c1782687922.png/small', // Neftchi Fergana
    'espn:15107' => $badge.'url13x1722468959.png/small', // Tractor
    'espn:20912' => $badge.'oyq9801617889653.png/small', // Al-Quwa Al-Jawiya
    'espn:21575' => $badge.'qghkxn1720532526.png/small', // Al-Shamal

    // O'zbekiston Superligasi (Wikipedia). Mash'al bazada topilmadi,
    // rasmi topilsa shu yerga 'wikipedia:mashal' kaliti bilan qo'shiladi.
    'wikipedia:navbahor' => $badge.'p4dsce1656015182.png/small',
    'wikipedia:nasaf' => $badge.'ezlsi91724091113.png/small',
    'wikipedia:lokomotiv' => $badge.'hof90x1583080445.png/small',
    'wikipedia:okmk' => $badge.'35f4321693024889.png/small',
    'wikipedia:buxoro' => $badge.'h15y8a1656015375.png/small',
    'wikipedia:qizilqum' => $badge.'nemslg1735489454.png/small',
    'wikipedia:dinamo' => $badge.'0simmt1735488958.png/small',
    'wikipedia:sogdiyona' => $badge.'5nfr6x1735489606.png/small',
    'wikipedia:andijon' => $badge.'fw4lrp1782688280.png/small',
    'wikipedia:xorazm' => $badge.'nanj981739029487.png/small',
    'wikipedia:bunyodkor' => $badge.'crm3u81583080177.png/small',
    'wikipedia:qoqon-1912' => $badge.'l8ks6k1735490690.png/small',
    'wikipedia:paxtakor' => $badge.'k0d31l1782687509.png/small',
    'wikipedia:neftchi' => $badge.'emqz5c1782687922.png/small',
    'wikipedia:surxon' => $badge.'vx5u5s1735489766.png/small',
];
