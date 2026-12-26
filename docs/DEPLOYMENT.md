# SPORTTV.PRO — Production Deployment

Laravel 12 / PHP 8.3 / PostgreSQL 16 / Redis 7, Docker Compose orqali,
Cloudflare proxy orqasida.

---

## 1. `.env` tayyorlash

```bash
cp .env.production.example .env
nano .env                      # DB_PASSWORD, MAIL_*, API_SECRET_TOKEN, ... to'ldiring
php artisan key:generate       # APP_KEY ni yozadi (yoki: docker compose run --rm app php artisan key:generate)
chmod 600 .env
chown root:root .env           # yoki deploy foydalanuvchisi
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
| `app` | `sporttv-app` | php-fpm (8.3), `.env` → `env_file` |
| `nginx` | `sporttv-nginx` | `127.0.0.1:8000:80`, `docker/nginx/default.conf` |
| `postgres` | `sporttv-postgres` | PG 16, `pgdata` volume, healthcheck |
| `redis` | `sporttv-redis` | Redis 7, healthcheck |
| `queue` | `sporttv-queue` | `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` |
| `scheduler` | `sporttv-scheduler` | `php artisan schedule:work` |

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
docker compose exec app php artisan config:cache
docker compose exec app php artisan route:cache
docker compose exec app php artisan view:cache
docker compose exec app php artisan optimize          # (ixtiyoriy, yuqoridagilarni jamlaydi)
npm ci && npm run build                               # public/build — Vite assetlari
```

Keyingi deploy'larda:

```bash
git pull
docker compose exec app composer install --no-dev --optimize-autoloader
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize:clear && docker compose exec app php artisan optimize
npm ci && npm run build
docker compose restart queue scheduler                # yangi kod worker'larga ham yetsin
```

> **Diqqat:** `queue` va `scheduler` eski kodni xotirada saqlaydi — har deploy'dan
> keyin ularni qayta ishga tushirish shart.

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

```bash
# 1) Health endpoint (bootstrap/app.php: health: '/up')
curl -I https://sporttv.pro/up                    # 200 kutiladi

# 2) APP_DEBUG o'chiqligi
docker compose exec app php artisan tinker --execute="var_dump(config('app.debug'), config('app.env'));"
# → bool(false) / string "production"
curl -s https://sporttv.pro/xatolik-sahifasi-yoq | grep -i "stack trace" && echo "XAVF: debug ochiq!"

# 3) .env git'da yo'qligi
git check-ignore -v .env                          # .gitignore:3 chiqishi kerak
git ls-files --error-unmatch .env 2>/dev/null && echo "XAVF: .env git'da!" || echo "OK"

# 4) Queue va scheduler ishlayotgani
docker compose ps queue scheduler                 # ikkalasi ham "Up"
docker compose logs --tail=30 scheduler           # vazifalar ro'yxati ko'rinadi
docker compose exec app php artisan queue:monitor default

# 5) Redis haqiqatan ishlayotgani (file keshga qaytib qolmaganini tekshirish)
docker compose exec app php artisan tinker --execute="Cache::put('ping','ok',10); var_dump(Cache::get('ping'), config('cache.default'));"
docker compose exec redis redis-cli dbsize        # 0 dan katta bo'lishi kerak

# 6) Stream salomatligi va sitemap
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
  **`env_file: .env`** sifatida ulaydi — ya'ni `.env` konteynerga tashqaridan
  beriladi, image ichida saqlanmaydi. Shunday qolishi kerak.
- `Dockerfile` da `COPY . .` bor, lekin `.dockerignore` da `.env`,
  `.env.backup`, `.env.production` ro'yxatda — demak maxfiy fayllar
  image'ga **tushmaydi** (tekshirildi). `.dockerignore` dan bu qatorlarni
  hech qachon olib tashlamang: image registry'ga chiqsa, sirlar ham chiqadi.
- `.env` ni hech qachon `COPY`, `ARG` yoki `ENV` orqali image'ga joylamang.
  Sirlar faqat `env_file` / docker secrets / host muhit o'zgaruvchilari orqali.
- Agar image'ni registry'ga push qilsangiz, tekshiring:
  ```bash
  docker run --rm --entrypoint sh sporttv-app -c 'ls -la /var/www/html/.env' # "No such file" kutiladi
  ```

### Yana ikkita nuance

- **Bind mount `config:cache` ni soya qiladi.** `Dockerfile` build paytida
  `config:cache` / `route:cache` / `view:cache` bajaradi, lekin compose'da
  `.:/var/www/html` ulangani uchun image ichidagi `bootstrap/cache` host
  papkasi bilan almashtiriladi. Shuning uchun 3-bo'limdagi cache buyruqlari
  konteyner ko'tarilgandan **keyin** qayta bajarilishi shart. (Toza production
  uchun bind mount'ni olib tashlab, faqat `./storage` ni ulash tavsiya etiladi.)
- **Build paytidagi `config:cache` `.env` ni o'qiydi.** `.env` image'da
  yo'qligi uchun u default qiymatlar bilan keshlanadi — bu kesh ishlatilmasligi
  kerak, deploy'da albatta `php artisan config:cache` ni qayta ishga tushiring.
