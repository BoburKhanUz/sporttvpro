import './bootstrap';

// O'yin vaqtlarini tashrifchining O'Z vaqt mintaqasiga o'giradi.
// Alpine'dan OLDIN import qilinadi: Alpine sahifani qayta chizgunicha
// vaqtlar allaqachon to'g'rilangan bo'lsin.
import './local-time';

// Alpine.js
import Alpine from 'alpinejs';
window.Alpine = Alpine;

// Alpine komponentlari — `Alpine.start()` dan OLDIN ro'yxatdan o'tishi
// SHART, aks holda `x-data="liveScoreboard(...)"` topilmay xato beradi.
import './live-scoreboard';
import './player';

Alpine.start();
