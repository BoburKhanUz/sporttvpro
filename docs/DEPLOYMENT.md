# SPORTTV.PRO — Production Deployment

Laravel 12 / PHP 8.3 / PostgreSQL 16 / Redis 7, Docker Compose orqali,
Cloudflare proxy orqasida.

---

## 1. `.env` tayyorlash

```bash
cd backend
cp .env.production.example .env
nano .env                      # DB_PASSWORD, MAIL_*, API_SECRET_TOKEN, ... to'ldiring
php artisan key:generate       # APP_KEY ni yozadi (host'da PHP bo'lmasa, repo ildizidan: docker compose run --rm app php artisan key:generate)
chmod 600 .env
chown root:root .env           # yoki deploy foydalanuvchisi
cd ..                          # docker compose buyruqlari repo ildizidan
```

To'ldirilishi **majburiy** kalitlar:

| Kalit | Izoh |
|---|---|
| `APP_KEY` | `key:generate` bilan hosil qilinadi |
| `DB_PASSWORD` | `docker-compose.yml` dagi `POSTGRES_PASSWORD` bilan bir xil bo'lsin |
| `API_SECRET_TOKEN` | `openssl rand -hex 32` |
| `MAIL_HOST` / `MAIL_USERNAME` / `MAIL_PASSWORD` | SMTP; `MAIL_MAILER=log` production uchun yaramaydi |
| `LOG_SLACK_WEBHOOK_URL` | xatoliklar Slack'ga ketishi uchun (ixtiyoriy, lekin tavsiya etiladi) |
| `TINYMCE_API_KEY` | admin panel redaktori |

---

## 2. Konteynerlarni ko'tarish

`docker-compose.yml` da 6 ta xizmat **allaqachon mavjud** (tekshirildi):

| Xizmat | Konteyner | Vazifasi |
|---|---|---|
| `app` | `sporttv-app` | php-fpm (8.3): `www` pool 9000, `stream` pool 9001; `.env` → `env_file` |
| `nginx` | `sporttv-nginx` | `127.0.0.1:8000:80`, `docker/nginx/default.conf` |
| `postgres` | `sporttv-postgres` | PG 16, `pgdata` volume, healthcheck |
| `redis` | `sporttv-redis` | Redis 7, healthcheck |
| `queue` | `sporttv-queue` | `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` |
| `scheduler` | `sporttv-scheduler` | `schedule:clear-cache`, so'ng `schedule:work`. **Faqat bitta nusxada** — `--scale` qilinsa bir nusxa ikkinchisining qulflarini tozalaydi |

```bash
docker compose build --no-cache
docker compose up -d
docker compose ps              # hammasi "Up" / "healthy" bo'lishi kerak
```

> **Portlar:** nginx faqat `127.0.0.1:8000` ni ochadi, TLS yo'q. Oldiga host'dagi
> reverse proxy (yoki Cloudflare Tunnel) qo'yiladi — 443 → `127.0.0.1:8000`.
> `postgres` va `redis` portlari `127.0.0.1` ga bog'langan, tashqariga ochiq emas.

---

## 3. Deploy buyruqlari

```bash
docker compose exec app php artisan migrate --force
docker compose exec app php artisan storage:link
docker compose exec app php artisan db:seed --force     # FAQAT birinchi o'rnatishda
docker compose exec app php artisan config:cache
docker compose exec app php artisan route:cache
docker compose exec app php artisan view:cache
docker compose exec app php artisan optimize          # (ixtiyoriy, yuqoridagilarni jamlaydi)
(cd backend && npm ci && npm run build)               # public/build — Vite assetlari
```

`db:seed` tillar, sport turlari, ligalar, rollar, teglar, reklama slotlari va RSS
manbalarni yozadi. `APP_ENV=production` da demo kanal va maqolalar **yozilmaydi**.

Birinchi admin (parolni buyruqqa yozmang — so'raladi, tarixda qolmaydi):

```bash
docker compose exec app php artisan tinker
```
```php
App\Models\User::create(['name' => 'Admin', 'email' => 'siz@example.com', 'password' => Laravel\Prompts\password('Parol'), 'is_admin' => true]);
```

Keyingi deploy'larda:

```bash
git pull
docker compose exec app composer install --no-dev --optimize-autoloader
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize:clear && docker compose exec app php artisan optimize
(cd backend && npm ci && npm run build)
docker compose restart queue scheduler                # yangi kod worker'larga ham yetsin
```

**`docker/` yoki `docker-compose.yml` o'zgargan bo'lsa** `git pull` dan
keyin darhol image'ni qayta yig'ing — PHP va FPM sozlamasi image ichida
(`/usr/local/etc`), bind mount uni yangilamaydi:

```bash
docker compose build                                  # app, queue, scheduler
docker compose up -d
docker compose restart nginx                          # default.conf bitta fayl sifatida ulangan, o'zi yangilanmaydi
```

> **Diqqat:** nginx yangi, image eski bo'lsa `/stream-proxy/*` **502** beradi
> (eski image'da 9001 port yo'q) — oqimlar o'chadi, sayt esa ishlayveradi.

> **Diqqat:** `queue` va `scheduler` eski kodni xotirada saqlaydi — har deploy'dan
> keyin ularni qayta ishga tushirish shart. Restart paytida o'ldirilgan cron
> vazifasining qulfi scheduler ko'tarilganda o'zi tozalanadi.

### PHP-FPM pool'lari va RAM

HLS segmentlari PHP orqali o'tadi va ishchini 15 soniyagacha band qiladi. Shuning
uchun `/stream-proxy/` alohida `stream` pool'da: u to'lsa pleyer kutadi, sayt emas.
O'lchamlar `.env` da:

| Server RAM | `FPM_APP_MAX_CHILDREN` | `FPM_STREAM_MAX_CHILDREN` |
|---|---|---|
| 2 GB (sukut) | 8 | 8 |
| 4 GB | 16 | 24 |
| 8 GB va ko'p | 30 | 50 |

Boshqa hajm uchun: `(RAM − 1 GB) / 50 MB` — ikkala pool **yig'indisining** yuqori
chegarasi. 1 GB — OS, Postgres, Redis, queue, cron va opcache uchun; 50 MB — bitta
ishchining o'z xotirasi (20 MB lik segmentda ~45 MB o'lchangan). Jadval ataylab
bundan past.

- **Yig'indi 80 dan oshmasin**: har ishchi bitta Postgres ulanishi oladi, sukut
  `max_connections` esa 100. Ko'proq kerak bo'lsa avval o'shani oshiring.
- `FPM_APP_MAX_CHILDREN` **3 dan kichik** yoki ikkala qiymatdan biri **bo'sh**
  bo'lsa FPM ko'tarilmaydi.
- `stream` sig'imi ≈ ishchilar × segment uzunligi / yuklash vaqti. 6 soniyalik
  segment 0,5 soniyada yuklansa 8 ishchi ≈ 96 tomoshabin.

O'zgartirgandan keyin `docker compose up -d app` (`restart` `.env` ni qayta
o'qimaydi). Pool torlik qilayotganini FPM o'zi yozadi:

```bash
docker compose logs app | grep max_children           # "[pool stream] server reached pm.max_children"
```

---

## 4. Cloudflare orqasida — ishonchli proxy'lar

`bootstrap/app.php` da `trustProxies` aniq ro'yxat bilan chaqiriladi: Docker/host
ichki tarmoqlari + Cloudflare diapazonlari. `at: '*'` ga qaytarmang — u holda
`X-Forwarded-For` ni qalbakilashtirib login limitini chetlab o'tish mumkin.

`X-Forwarded-Host` ga ataylab ishonilmaydi. Production'da barcha havolalar
`APP_URL` dan yasaladi, shuning uchun `.env` dagi `APP_URL` **to'g'ri domen
bo'lishi shart** — aks holda sitemap va canonical havolalar buziladi.

nginx porti faqat `127.0.0.1:8000` da ochiladi. Reverse proxy boshqa mashinada
bo'lsa, `docker-compose.yml` dagi bog'lanishni o'sha tarmoqqa moslang.

Diapazonlar vaqti-vaqti bilan yangilanadi — deploy oldidan
<https://www.cloudflare.com/ips/> dan solishtiring.

Cloudflare panelida:

- SSL/TLS rejimi — **Full (strict)**
- "Always Use HTTPS" — yoqilgan (`SESSION_SECURE_COOKIE=true` shuni talab qiladi)
- `CF-IPCountry` header — yoqilgan (locale aniqlash va `AdService` geo-targeting shunga tayanadi)
- HLS proxy (`/stream-proxy/*`) uchun keshlash **o'chirilgan** bo'lsin

---

## 5. Deploy'dan keyingi tekshirish ro'yxati

Qidiruv tizimlari, previewlar va kuzatuv: [SPORTTV_PRO_AUDIT.md](SPORTTV_PRO_AUDIT.md), 9-bo'lim.

```bash
# 1) Health endpoint (bootstrap/app.php: health: '/up')
curl -I https://sporttv.pro/up                    # 200 kutiladi

# 2) APP_DEBUG o'chiqligi
docker compose exec app php artisan tinker --execute="var_dump(config('app.debug'), config('app.env'));"
# → bool(false) / string "production"
curl -s https://sporttv.pro/xatolik-sahifasi-yoq | grep -i "stack trace" && echo "XAVF: debug ochiq!"

# 3) .env git'da yo'qligi
git check-ignore -v backend/.env                  # backend/.gitignore qatori chiqishi kerak
git ls-files --error-unmatch backend/.env 2>/dev/null && echo "XAVF: .env git'da!" || echo "OK"

# 4) Queue va scheduler ishlayotgani
docker compose ps queue scheduler                 # ikkalasi ham "Up"
docker compose logs --tail=30 scheduler           # vazifalar ro'yxati ko'rinadi
docker compose exec app php artisan queue:monitor default

# 5) Redis haqiqatan ishlayotgani (file keshga qaytib qolmaganini tekshirish)
docker compose exec app php artisan tinker --execute="Cache::put('ping','ok',10); var_dump(Cache::get('ping'), config('cache.default'));"
docker compose exec redis redis-cli dbsize        # 0 dan katta bo'lishi kerak

# 6) PHP sozlamasi image'ga tushgani (2M ko'rinsa — image qayta yig'ilmagan)
docker compose exec app php -r 'echo ini_get("upload_max_filesize"), PHP_EOL;'   # 10M
docker compose exec app php-fpm -tt 2>&1 | grep -E '\[(www|stream)\]|max_children'

# 7) Stream salomatligi va sitemap
docker compose exec app php artisan stream:health-check
curl -s https://sporttv.pro/sitemap.xml | head
```

Qo'shimcha qo'lda tekshiriladi:

- `/en`, `/uz`, `/ru` ochiladi, `/` to'g'ri locale'ga redirect qiladi
- `/admin` login talab qiladi (`is_admin` tekshiruvi ishlaydi)
- Reklama slotlari ko'rinadi (`ADS_ENABLED=true`)
- `storage/logs/laravel.log` da `preventLazyLoading` ogohlantirishlari yo'q

---

## 6. Ogohlantirish — `.env` va Docker image

- `docker-compose.yml` da `app`, `queue`, `scheduler` xizmatlari `.env` ni
  **`env_file: ./backend/.env`** sifatida ulaydi — ya'ni `.env` konteynerga tashqaridan
  beriladi, image ichida saqlanmaydi. Shunday qolishi kerak.
- `docker/Dockerfile` da `COPY backend/ .` bor, lekin ildizdagi `.dockerignore` da
  `**/.env` va `**/.env.*` ro'yxatda — demak maxfiy fayllar
  image'ga **tushmaydi** (tekshirildi). `.dockerignore` dan bu qatorlarni
  hech qachon olib tashlamang: image registry'ga chiqsa, sirlar ham chiqadi.
- `.env` ni hech qachon `COPY`, `ARG` yoki `ENV` orqali image'ga joylamang.
  Sirlar faqat `env_file` / docker secrets / host muhit o'zgaruvchilari orqali.
- Agar image'ni registry'ga push qilsangiz, tekshiring:
  ```bash
  docker run --rm --entrypoint sh sporttv-app -c 'ls -la /var/www/html/.env' # "No such file" kutiladi
  ```

### Yana ikkita nuance

- **Bind mount `config:cache` ni soya qiladi.** `docker/Dockerfile` build paytida
  `config:cache` / `route:cache` / `view:cache` bajaradi, lekin compose'da
  `./backend:/var/www/html` ulangani uchun image ichidagi `bootstrap/cache` host
  papkasi bilan almashtiriladi. Shuning uchun 3-bo'limdagi cache buyruqlari
  konteyner ko'tarilgandan **keyin** qayta bajarilishi shart. (Toza production
  uchun bind mount'ni olib tashlab, faqat `./backend/storage` ni ulash tavsiya etiladi.)
- **Build paytidagi `config:cache` `.env` ni o'qiydi.** `.env` image'da
  yo'qligi uchun u default qiymatlar bilan keshlanadi — bu kesh ishlatilmasligi
  kerak, deploy'da albatta `php artisan config:cache` ni qayta ishga tushiring.
