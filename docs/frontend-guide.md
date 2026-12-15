# Инструкция для фронтенд-разработчика

Как поднять бэкенд каталога игровых серверов локально и подключить к нему фронтенд на React или Vue.

- Бизнес-требования: [tz.md](tz.md), решения в разделе 0 главнее остального текста.
- Полный контракт API: [openapi.json](openapi.json) (OpenAPI 3), в dev — Swagger UI на http://localhost:8080/api/doc.

---

## 1. Поднять бэкенд

Нужен **Docker Desktop**. Всё остальное (PHP, PostgreSQL, Redis, почта) работает в контейнерах.

```powershell
cd symfony-docker
./setup.ps1
```

Скрипт собирает контейнеры, ставит зависимости и запускает стек. Затем — схема БД и первый администратор:

```bash
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console app:admin:create admin@example.com --role=administrator
```

Пароль команда спросит в терминале (минимум 12 символов, как и для любого нового или сменяемого пароля аккаунта админки). Вводите его интерактивно: команда выше без флага `-T`. Не передавайте пароль пайпом или через `sh -c 'printf …'` из PowerShell — кавычки и переводы строк там искажаются. Забытый пароль администратора меняет другой администратор: `PUT /api/v1/admin/admins/{id}`.

| Сервис | Адрес |
|---|---|
| API | http://localhost:8080/api/v1 |
| Документация API (Swagger UI) | http://localhost:8080/api/doc |
| Загруженные картинки | http://localhost:8080/uploads/... |
| Mailpit (входящие письма dev) | http://localhost:8025 |

Остановить: `docker compose stop`, запустить снова: `docker compose up -d`.

Если API отвечает `502 Bad Gateway` после пересоздания контейнеров — `docker compose restart nginx`.

**Медленные ответы в dev (1–3 с на запрос)** — особенность Docker Desktop на Windows: код бэкенда читается с диска Windows через bind mount. Это не баг API и в продакшене не повторится. Ускорить можно, перенеся проект в файловую систему WSL2 (например, `\\wsl$\Ubuntu\home\<user>\serversside`) и запуская `docker compose` оттуда.

---

## 2. Важно до выбора стека

### SEO требует серверного рендеринга

Публичные страницы (главная, страница игры, новости) индексируются поисковиками: мета-теги, canonical, hreflang должны быть в HTML, который отдаёт сервер. Обычное SPA на Vite этого не даёт.

- **Публичный сайт** — Next.js (React) или Nuxt (Vue).
- **Админ-панель** — можно обычным SPA на Vite (React или Vue): ей SEO не нужно.

### CORS не настроен — ходим через прокси

Бэкенд не отдаёт CORS-заголовки, поэтому браузер не пустит запросы с `localhost:3000` на `localhost:8080` напрямую. Решение без изменений на бэкенде — проксировать `/api` и `/uploads` через dev-сервер фронта: для браузера это тот же домен. Примеры ниже для каждого фреймворка.

В продакшене так же: фронт и API на одном домене (`/api` проксирует nginx или сервер Next/Nuxt). Если API будет на отдельном домене — нужно согласовать включение CORS на бэкенде.

### Схема URL сайта (согласована)

Язык — в пути:

| Страница | URL |
|---|---|
| Главная | `/{locale}` → `/ru`, `/en` |
| Новости | `/{locale}/news` |
| Новость | `/{locale}/news/{id}` → `/ru/news/5` |
| Страница игры | `/{locale}/games/{slug}` → `/ru/games/lineage-2` |
| Страница хроники | `/{locale}/games/{slug}/{chronicle}` → `/ru/games/lineage-2/interlude`, дальше `?page=2` |
| Страница группы рейтов (только Lineage 2) | `/{locale}/games/lineage-2/rates/{group}` → `/ru/games/lineage-2/rates/x1`, дальше `?page=2` |
| Страница открытий (только Lineage 2) | `/{locale}/games/lineage-2/new-servers` |

На эти адреса бэкенд строит canonical, hreflang и sitemap. Отдельных страниц серверов нет. Фильтры каталога — GET-параметры страницы игры.

---

## 3. Создать проект

### React + Next.js (публичный сайт)

```bash
npx create-next-app@latest frontend --typescript
```

`next.config.ts` — прокси на бэкенд:

```ts
import type { NextConfig } from 'next';

const API = process.env.API_ORIGIN ?? 'http://localhost:8080';

const nextConfig: NextConfig = {
  async rewrites() {
    return [
      { source: '/api/:path*', destination: `${API}/api/:path*` },
      { source: '/uploads/:path*', destination: `${API}/uploads/:path*` },
      // sitemap.xml и robots.txt сайта отдаёт бэкенд
      { source: '/sitemap.xml', destination: `${API}/api/v1/seo/sitemap.xml` },
      { source: '/robots.txt', destination: `${API}/api/v1/seo/robots.txt` },
    ];
  },
};

export default nextConfig;
```

В серверных компонентах (SSR) запросы идут с сервера Next напрямую — используйте абсолютный адрес `process.env.API_ORIGIN`; в браузере — относительный `/api/v1/...`.

### Vue + Nuxt (публичный сайт)

```bash
npx nuxi@latest init frontend
```

`nuxt.config.ts`:

```ts
export default defineNuxtConfig({
  routeRules: {
    '/api/**': { proxy: 'http://localhost:8080/api/**' },
    '/uploads/**': { proxy: 'http://localhost:8080/uploads/**' },
    '/sitemap.xml': { proxy: 'http://localhost:8080/api/v1/seo/sitemap.xml' },
    '/robots.txt': { proxy: 'http://localhost:8080/api/v1/seo/robots.txt' },
  },
});
```

### Админ-панель: Vite + React или Vue

```bash
npm create vite@latest admin -- --template react-ts
# или
npm create vite@latest admin -- --template vue-ts
```

`vite.config.ts`:

```ts
export default defineConfig({
  // plugins: [react()] или [vue()]
  server: {
    proxy: {
      '/api': 'http://localhost:8080',
      '/uploads': 'http://localhost:8080',
    },
  },
});
```

### Типы из OpenAPI (рекомендуется)

Типы запросов и ответов генерируются из контракта — не нужно описывать их руками:

```bash
npm i openapi-fetch
npm i -D openapi-typescript
npx openapi-typescript ../symfony-docker/docs/openapi.json -o src/api/schema.d.ts
```

Перегенерируйте после изменений API (бэкенд обновляет `docs/openapi.json` командой `nelmio:apidoc:dump`).

---

## 4. Правила API

### Формат ответов

```jsonc
// объект
{ "data": { "id": 1, "slug": "lineage-2", "name": "Lineage 2", "logo_url": null } }

// список с пагинацией (?page=1&per_page=20; per_page максимум 100, page от 1 до 100000, иначе 422 validation_failed с полем page)
{ "data": [ ... ], "meta": { "page": 1, "per_page": 20, "total": 135 } }

// ошибка
{ "error": { "code": "validation_failed", "message": "Request validation failed.",
             "violations": [ { "field": "email", "message": "..." } ] } }
```

- Все поля — `snake_case`. Даты — ISO 8601 (`2026-11-27T12:00:00+00:00`), дата открытия сервера — `Y-m-d`, время открытия `opening_time` — `HH:MM`; оба по московскому времени (UTC+3), без пояса в значении. Сервер, сохранённый до появления времени, отдаётся с `opening_time: null`: показывайте только дату.
- `204 No Content` — тела нет.

### Коды ошибок

| HTTP | `error.code` | Что делать |
|---|---|---|
| 401 | `unauthorized`, `invalid_token` | Нет или истёк токен — разлогинить, отправить на вход. При входе по cookie приходит только `unauthorized` |
| 401 | `invalid_credentials` | Неверный email/пароль на форме входа |
| 403 | `account_blocked` | Пользователь заблокирован |
| 403 | `csrf_check_failed` | Изменяющий запрос с cookie без заголовка `X-CSRF-Protection: 1`. Это не выход: вход действует |
| 403 | `forbidden` | Не хватает роли (Editor в разделе Administrator) |
| 404 | `not_found` | |
| 409 | конфликт: `already_liked`, `email_already_registered`, `game_slug_taken`… | Показать сообщение |
| 422 | `validation_failed` + `violations` | Подсветить поля |
| 422 | бизнес-правило: `invalid_attributes`, `premium_position_required`… | Показать сообщение, у некоторых есть `violations` |
| 422 | `invalid_reset_token` | Ссылка восстановления пароля недействительна: истекла, использована, заменена новой |
| 429 | `too_many_requests` | Заголовок `Retry-After` — через сколько секунд повторить |

`violations[].field` — путь в теле запроса: `email`, `name.ru`, `fields[0].type`, `attributes.chronicles`.

`violations[].code` — необязательный стабильный ключ ошибки поля. Есть только там, где описан; сейчас один: `password_too_simple` (новый пароль посетителя слишком простой, ниже). Показывайте `message`, а различайте ошибки по `code`, не по тексту.

### Язык

Каждый запрос — с заголовком `Accept-Language: ru` или `en` по локали из URL. Тексты приходят на этом языке; если перевода нет — на русском. Админские эндпоинты отдают все переводы сразу: `{"ru": "...", "en": "..."}` (русский обязателен).

### Авторизация

Два независимых вида входа: пользователь сайта и администратор. Токен пользователя не подходит к админке, и наоборот. Регистрация (`POST /auth/register`) не входит — после неё нужно войти.

| Кто | Срок | Чем пользуется |
|---|---|---|
| Пользователь сайта | 30 дней от входа | лайки, `/auth/me`, `/auth/session`, смена пароля |
| Администратор | 12 часов от входа | всё под `/api/v1/admin/` |

Продления нет. Выход отзывает токен на сервере, другие входы того же человека не затрагивает.

#### Браузер: HttpOnly cookie

Скрипт страницы токен не видит и не хранит. API сам ставит cookie, браузер отправляет её сам.

| Действие | Пользователь сайта | Администратор |
|---|---|---|
| Вход | `POST /api/v1/auth/session` `{email, password}` → `204` | `POST /api/v1/admin/auth/session` `{email, password}` → `204` |
| Кто вошёл | `GET /api/v1/auth/session` → `{ "user": {...} }` или `{ "user": null }` | `GET /api/v1/admin/auth/me` (`401` — на `/admin/login`) |
| Выход | `DELETE /api/v1/auth/session` → `204` | `DELETE /api/v1/admin/auth/session` → `204` |

| Cookie | `site_session` | `admin_session` |
|---|---|---|
| `Path` | `/` | `/api/v1/admin` (на страницы не отправляется) |
| `SameSite` | `Lax` | `Strict` |
| `Max-Age` | 30 дней | 12 часов |
| `HttpOnly` | да | да |
| `Secure` | на https (настройка `AUTH_COOKIE_SECURE`, в dev выключена) | так же |

- Токена нет ни в теле ответа, ни в `GET /auth/session`. Ответы `…/auth/session` и все ответы `/api/v1/admin/…` — `Cache-Control: no-store`.
- Браузер ходит только на адрес сайта: `/api` проксирует Next. CORS на API выключен и не включается.
- Недействительная cookie (истекла, отозвана, испорчена, аккаунт заблокирован) равна её отсутствию: публичные методы, вход, регистрация и обратная связь работают как для гостя, защищённые отвечают `401 unauthorized`. API не удаляет cookie при `401`: она ничему не мешает. Не вызывайте `DELETE …/session` в ответ на `401` — он завершит новый вход, сделанный в другой вкладке.
- Вход не читает прежнюю cookie сессии: новый вход заменяет её новым токеном. Вход в админку читает только cookie доверенного устройства `admin_trusted_device` (ниже).
- Выход с недействительной cookie или без неё — тоже `204`. Ошибка `5xx` при выходе значит, что вход ещё действует и cookie не удалена: покажите ошибку.
- `GET /auth/session` с ответом `5xx` или без связи — это не «гость».
- Старая cookie `user_token` и `localStorage['admin_token']` API больше не читает (их удаляет фронтенд, токены в базе истекут сами).

**Защита от подделки запросов.** Каждый `POST`, `PUT`, `PATCH`, `DELETE` из браузера отправляет заголовок `X-CSRF-Protection: 1`, в том числе с `FormData` (`Content-Type` для неё не задавайте). Без заголовка, а также с `Sec-Fetch-Site` не `same-origin` (его ставит браузер), cookie не используется: защищённый метод отвечает `403 csrf_check_failed`, публичный выполняется как для гостя. Вход и выход через `…/auth/session` требуют заголовок всегда, даже без cookie; отклонённая попытка входа не тратит лимит.

**Серверные компоненты Next.js** ходят на `API_ORIGIN` напрямую и передают cookie сами: заголовок `Cookie: site_session=<значение>`, только эту cookie и только если значение подходит под `^[0-9a-f]{64}$`. С недействительной cookie API ответит как гостю (`liked: false`), повторять запрос без неё не нужно. Значение не передавайте в клиентские компоненты и не пишите в логи.

#### Клиенты без браузера: Bearer

Заголовок `Authorization: Bearer <token>`. Вход: `POST /api/v1/auth/login` или `POST /api/v1/admin/auth/login` → `{ "access_token", "token_type": "Bearer", "expires_at" }`, выход — `POST …/auth/logout`. Защита от подделки для Bearer не нужна. Если в запросе есть Bearer, cookie не читается; неверный Bearer — `401 invalid_token` на любом методе.

Лимиты: вход — 5 попыток в минуту (общие для `login` и `session` своей части), регистрация — 10 в час, лайки — 30 в минуту, обратная связь — 5 в час (с одного IP).

Вход посетителя (`POST /api/v1/auth/session` и `/login`) дополнительно ограничен по аккаунту (T-092): после 10 неверных попыток за 15 минут по одному email (с любых IP, через `login` и `session` вместе) следующая попытка разрешена через 30 с, дальше задержка удваивается до 15 минут. Во время задержки приходит тот же `429 too_many_requests` с `Retry-After` (до 900 с), даже при верном пароле; тело как у лимита по IP, ответ одинаков для существующего и несуществующего email. Успешный вход и сброс пароля по ссылке счётчик обнуляют. Полной блокировки нет. На сайте: меньше 60 с — «Повторите через N с.», 60 с и больше — в минутах с округлением вверх, без `Retry-After` — «Повторите позже»; кнопка входа доступна сразу, email не стирается. Простоту пароля вход не проверяет: старые пароли работают.

Вход в админку дополнительно ограничен по аккаунту: после 10 неверных попыток за 15 минут по одному email (с любых IP, через `login` и `session` вместе) следующая попытка разрешена через 30 с, дальше задержка удваивается до 15 минут. Во время задержки приходит тот же `429 too_many_requests` с `Retry-After` (до 900 с), даже при верном пароле; ответ одинаков для существующего и несуществующего email. Успешный вход счётчик аккаунта не обнуляет: неудачи уходят из него только по времени. Показывайте ожидание по `Retry-After`, для больших значений — в минутах. Полной блокировки нет.

**Доверенное устройство админки.** Успешный вход (`POST /api/v1/admin/auth/session` → `204`, `POST /api/v1/admin/auth/login` → `200`) ставит вторую cookie — `admin_trusted_device`. Она не сессия и ни к чему не даёт доступа. Браузер, который присылает её при следующем входе в тот же аккаунт, не попадает под задержку по аккаунту: злоумышленник, перебирающий пароль с других адресов, не может закрыть администратору вход из его браузера.

| Cookie | `admin_trusted_device` |
|---|---|
| `Path` | `/api/v1/admin/auth` (отправляется только на эндпоинты входа и выхода админки) |
| `SameSite` | `Strict` |
| `Max-Age` | 30 дней, отсчёт заново при каждом успешном входе |
| `HttpOnly` | да |
| `Secure` | как у `admin_session` (`AUTH_COOKIE_SECURE`) |

- Фронтенду делать ничего не нужно, кроме того, что уже нужно для `admin_session`: запрос входа идёт на адрес сайта (`/api` проксирует Next), браузер сам принимает и отправляет cookie. Прокси должен передавать все заголовки `Set-Cookie` ответа (на `204` их два) и заголовок `Cookie` запроса. Значение не читайте, не храните и не разбирайте.
- Cookie ставится только при успешном входе. При `401`, `403`, `415`, `422`, `429` она не ставится, не продлевается и не удаляется.
- `POST /api/v1/admin/auth/login` и `/session` принимают только тело `application/json`. Форма (`application/x-www-form-urlencoded`, `multipart/form-data`) и другие типы получают `415 unsupported_media_type`: чужой сайт не может HTML-формой войти в браузере администратора и подменить его доверенное устройство. Клиент админки уже шлёт JSON.
- С cookie пароль проверяется как обычно, лимит по IP (5 в минуту) действует. Неверные пароли с ней считаются по отдельному счётчику этого устройства с теми же числами (10 за 15 минут, затем 30 с и далее): `429` с `Retry-After` может прийти и по нему. Тело всех `429` одинаковое.
- Cookie другого аккаунта, просроченная, испорченная или отозванная молча не учитывается: ответ такой же, как без неё, без отдельной ошибки.
- Выход (`DELETE …/admin/auth/session`, `POST …/admin/auth/logout`) её не удаляет и не отзывает — так и задумано. Новый пароль аккаунта (`PUT /api/v1/admin/admins/{id}` с `password`) и удаление аккаунта отзывают все его доверенные устройства; при следующем успешном входе браузер получит новую cookie. Смена роли ничего не отзывает.
- Один браузер помнит одно доверенное устройство: вход в другой аккаунт заменяет cookie.

Пароль аккаунта админки (Administrator и Editor) при создании и смене — от 12 символов, иначе `422 validation_failed` с `violations[].field` = `password`. Существующие пароли короче 12 символов продолжают работать при входе. Пароль посетителя — по-прежнему от 8 символов.

**Новый пароль посетителя** (регистрация — поле `password`, смена — `new_password`, сброс по ссылке — `password`) от 8 до 4096 символов и не заведомо простой (T-092): повторы (`aaaaaaaa`, `12121212`), последовательности (`12345678`, `87654321`, `abcdefgh`), распространённые пароли (`password`, `qwerty123`, `йцукенгш`). Регистр, пробелы и полноширинные символы не помогают. Простой пароль → `422 validation_failed`, у поля `violations[].code` = `password_too_simple`, `message` на языке запроса. Пустой или короткий пароль получает только свою ошибку, без `code`. При смене пароля новое поле проверяется раньше текущего пароля. Список и правила на сайте не повторяйте: проверяет только API. Пароли администраторов этим правилом не проверяются.

### Пример клиента

```ts
// src/api/client.ts
import createClient from 'openapi-fetch';
import type { paths } from './schema';

// В браузере: cookie отправляет сам браузер, токен скрипту недоступен.
export function apiClient(locale: 'ru' | 'en') {
  const client = createClient<paths>({
    baseUrl: '', // через прокси сайта
    headers: { 'Accept-Language': locale },
  });
  client.use({
    onRequest({ request }) {
      if (!['GET', 'HEAD'].includes(request.method)) {
        request.headers.set('X-CSRF-Protection', '1');
      }
      return request;
    },
  });
  return client;
}

// использование
const { data, error } = await apiClient('ru').GET('/api/v1/games/{slug}/catalog', {
  params: { path: { slug: 'lineage-2' } },
});
```

---

## 5. Публичный сайт: что откуда брать

### Список игр и страница игры

| Что | Запрос |
|---|---|
| Меню игр | `GET /api/v1/games` |
| Страница игры по блокам (как на l2oops) | `GET /api/v1/games/{slug}/catalog` |
| SEO страницы | `GET /api/v1/seo?page=game&slug={slug}` |

`/catalog` отдаёт группы уже в порядке страницы, а внутри — серверы в нужном порядке (премиум по позиции, затем обычные по `sort_mode` группы). Фронт ничего не сортирует и не группирует:

```jsonc
{ "data": {
  "game": { "id": 1, "slug": "lineage-2", "name": "Lineage 2", "logo_url": "http://.../uploads/2026/11/ab12.png" },
  "servers_total": 23,
  "groups": [
    { "id": 1, "code": "upcoming", "title": "Скоро откроются", "display_mode": "list",
      "servers": [
        { "placement_type": "premium", "position": 1,
          "server": { "id": 3526, "name": "Scryde", "url": "https://...", "logo_url": null, "is_vip": true,
                      "description": "...", "likes_count": 250, "online": 1200, "max_online": 3000,
                      "opening_date": "2026-11-27", "opening_time": "21:00",
                      "attributes": [
                        { "key": "rates", "type": "text", "label": "Рейты", "value": "x5", "value_label": null },
                        { "key": "chronicles", "type": "select", "label": "Хроники", "value": "high-five", "value_label": "High Five" }
                      ] } }
      ] }
  ] } }
```

`display_mode` группы — вид блока: `list` (список серверов, как раньше) или `cards` (карточка на сервер с полным описанием `description`, без пустых слотов-заглушек; их выводит фронт, бэкенд не отдаёт). Поле есть всегда. `description` приходит целиком строкой на языке запроса с переносами `\n`, без HTML-обработки: ссылки и экранирование делает фронт.

**Характеристики** выводятся универсальным циклом по `attributes` — набор полей у каждой игры свой. Что показывать:

| `type` | Показать |
|---|---|
| `text` | `value` (строка на языке запроса) |
| `number`, `date` | `value` |
| `boolean` | `value` → «Да/Нет» |
| `select` | `value_label` (`value` — системный код) |
| `multi_select` | `value_label` — массив подписей |

`premium` в `placement_type` — повод выделить карточку визуально.

`is_vip` (boolean, есть всегда, T-136) — у сервера, которого разместила администрация, показывайте метку «VIP» на месте логотипа, если логотипа нет (`logo_url: null`). `false` — сервер добавлен автоматическим импортом (CS2 из monitoringcs2): ни метки, ни буквы. Поле есть у серверов в `GET /games/{slug}/catalog` и `GET /games/{slug}/servers`. Не путайте с характеристикой `vip` шаблона CS2 (VIP-плагин на сервере). В админке — то же поле `is_vip` в ответе `/api/v1/admin/servers`; в запросе `POST`/`PUT` оно необязательное: без него новый сервер получает `true`, а при изменении значение не меняется.

**Вид страницы игры (T-118)** выбирается по `servers_total` — числу видимых серверов игры без учёта лимитов групп:

- `servers_total > 0` — каталог: группы, поиск, сортировка, фильтры;
- `servers_total = 0` — страница «ради новостей»: H1 (`h1` из `/seo`), описание игры — блок `seo_game_{slug, «-» → «_»}` из `GET /api/v1/content-blocks` (обычный текст, абзацы через пустую строку), новости игры — `GET /api/v1/news?game={slug}` со ссылками на `/{locale}/news/{id}`. Панели поиска, сортировки и фильтров, текста о пустом каталоге и блоков групп нет, даже если группы у игры есть.

С T-136 игры с серверами сообщества (у них есть шаблон характеристик; с T-138 это Lineage 2 и CS2) при `servers_total = 0` показывают раздел серверов с пустым списком и описанием, без новостей. Такая страница индексируется, если у игры есть описание на RU и EN; страница «ради новостей» (игра без шаблона) — как раньше, с описанием RU+EN и хотя бы одной опубликованной новостью.

**Скрытая игра (T-138).** Игру, выключенную в админке (`is_active: false`), сайт не показывает: её нет в `GET /games`, `GET /games/{slug}`, `/catalog`, `/filters`, `/servers`, `GET /seo?page=game&slug=…` и `GET /news?game={slug}` отвечают `404`, в sitemap её нет, а блок `seo_game_…` не приходит в `GET /content-blocks`. Её новости в общей ленте остаются, пока опубликованы (у такой новости `game: null`); при скрытии 7 игр в T-138 их новости сняты с публикации миграцией.

### Фильтры и поиск

1. `GET /api/v1/games/{slug}/filters` — какие фильтры есть: `key`, `type` (`select`, `multi_select`, `boolean`), `label`, `options[{value, label, rate_group}]`. `rate_group` (T-160) — код страницы группы рейтов (`/games/{slug}/rates/{rate_group}`: `x1`, `x2-x10`, `x11-x100`, `x101-x9999`, `x10k-plus`), в которую входит значение; не `null` только у вариантов фильтра `rates` игры со страницами групп рейтов (Lineage 2) и стандартного значения (`x50`, `x15k`), у остальных вариантов всегда `null`. Фильтр серверов по-прежнему принимает `value`. Только фильтры, которые делят видимые серверы (T-118): у выбора — не меньше двух разных значений среди серверов и только варианты, у которых есть серверы; «да/нет» — если есть и «да», и «нет». У игры без видимых серверов — `[]`: панель фильтров не показывайте.
2. `GET /api/v1/games/{slug}/servers?{key}={value}&...` — серверы с фильтрами:
   - несколько значений одного фильтра через запятую — «или»: `chronicles=high-five,interlude`;
   - разные фильтры — «и»: `chronicles=interlude&modes=pvp`;
   - boolean: `pvp=true`;
   - `search` — по названию, `sort` (`created_at`, `opening_date`, `likes_count`, `online`, `name`), `order` (`asc`/`desc`), `page`, `per_page`. `opening_date` сортирует по дате, затем по времени в том же направлении; сервер без времени — после серверов со временем того же дня, без даты — в конце.

   Неизвестный фильтр или значение — `422 invalid_filters`. Отправляйте только то, что пришло из `/filters`. Вариант шаблона, который сейчас скрыт в `/filters` (у него нет серверов), `/servers` принимает и отвечает пустым списком — старые ссылки не ломаются.

Страница с параметрами фильтра не индексируется отдельно: canonical из `/seo` всегда указывает на страницу игры без параметров. Для поиска у хроник есть свои страницы.

### Страницы хроник

| Что | Запрос |
|---|---|
| Ссылки на хроники (только те, где есть серверы) | `GET /api/v1/games/{slug}/chronicles` → `[{code, name, servers_count}]` |
| Данные страницы | `GET /api/v1/games/{slug}/chronicles/{chronicle}` → `game`, `code`, `name`, `servers_count`, `text_title`, `text` |
| Серверы страницы | `GET /api/v1/games/{slug}/servers?chronicles={chronicle}&sort=likes_count&order=desc&page=1&per_page=30` |
| SEO страницы | `GET /api/v1/seo?page=chronicle&slug={slug}&chronicle={chronicle}&list_page=1` |

1. Сначала запросите данные страницы: неизвестная хроника, другой регистр или выключенная игра — `404`. `/servers` на неизвестную хронику отвечает `422`.
2. `text` — **обычный текст, не HTML**: выводите его текстовыми узлами, абзацы разделяет пустая строка. `text_title` — заголовок H2. Оба показывайте под списком и только на первой странице.
3. Номер страницы из адреса — целое от 1 до 100000, иначе считайте его первой страницей (`/servers` отвечает `422 validation_failed` с полем `page` на номер больше 100000). Передавайте его в `/servers` как `page`, в `/seo` как `list_page`.
4. `servers_count: 0` — хроника пустая: покажите сообщение. `robots` из `/seo` будет `noindex,follow`.

### Страницы групп рейтов и открытий Lineage 2 (T-122)

Есть только у игры `lineage-2`; у другой, выключенной или несуществующей игры все адреса ниже отвечают `404 not_found`.

| Что | Запрос |
|---|---|
| Ссылки на страницы | `GET /api/v1/games/{slug}/landing-pages` → `{rate_groups: [{code, name, servers_count}], new_servers: {servers_count} \| null}` |
| Данные страницы группы | `GET /api/v1/games/{slug}/rates/{group}` → `game`, `code`, `name`, `servers_count`, `text_title`, `text` |
| Серверы страницы группы | `GET /api/v1/games/{slug}/rates/{group}/servers?page=N` |
| SEO страницы группы | `GET /api/v1/seo?page=rate_group&slug={slug}&rate_group={group}&list_page=N` |
| Страница открытий | `GET /api/v1/games/{slug}/new-servers` → `game`, `today`, `servers_count`, `sections`, `text_title`, `text` |
| SEO страницы открытий | `GET /api/v1/seo?page=new_servers&slug={slug}` |

Группы (порядок постоянный, регистр кода важен): `x1` — Лоурейт x1 / Low Rate x1; `x2-x10` — Рейты x2–x10 / Rates x2–x10; `x11-x100` — Рейты x11–x100 / Rates x11–x100; `x101-x9999` — Хай-рейт x101–x9999 / High Rate x101–x9999; `x10k-plus` — Сверхвысокие рейты x10k+ / Super High Rate x10k+. Сервер попадает в группу по значению поля `rates` (`x{N}` или `x{N}k`, `k` = ×1000; границы 1 / 2–10 / 11–100 / 101–9999 / от 10000); нестандартные значения (`gve` и т. п.) — ни в одной группе. Фильтр `?rates=` страницы игры не меняется.

1. `landing-pages`: `rate_groups` — всегда все пять групп, в том числе пустые; ссылку ставьте только при `servers_count > 0`. `new_servers.servers_count` — серверов на странице открытий, ссылку ставьте при `> 0`. У игры без этих страниц — `{"rate_groups": [], "new_servers": null}`.
2. Страница группы: `name` — короткое название для крошек. Серверы — 30 на странице (`per_page` не принимается), по лайкам, при равных — позже добавленный выше, Premium не поднимается. `page` — от 1 до 100000, иначе `422 validation_failed`; номер из адреса, не подходящий под правило, считайте первой страницей. `page ≥ 2` за последней страницей — `404` (первая страница пустой группы — `200` с пустым списком). `servers_count: 0` — группа пуста: покажите сообщение, `robots` из `/seo` будет `noindex,follow`.
3. Страница открытий: `sections` — всегда четыре раздела в порядке `today`, `next_7_days`, `later`, `recently_opened`, пустой раздел — `servers: []` (заголовки и строки пустых разделов — тексты сайта). `today` — дата по Москве (`Y-m-d`), по которой посчитаны разделы; день меняется в 00:00 МСК. Пагинации нет, GET-параметры игнорируются. `servers_count: 0` — все разделы пусты, `robots` будет `noindex,follow`.
4. `text_title` и `text` — как у хроник: обычный текст из `/admin/seo`, под списком, у группы только на первой странице; `null` — блока нет.
5. Серверы во всех списках — тот же объект, что в `/servers`, с `liked` текущего пользователя (передавайте cookie посетителя при SSR).

### Лайки

`POST /api/v1/servers/{id}/like` и `POST /api/v1/news/{id}/like` — только вошедшему пользователю (cookie с `X-CSRF-Protection: 1` или Bearer). Ответ: `{ "likes_count": 251, "liked": true }`. Повторный лайк — `409 already_liked`, гостю — `401` (покажите «войдите, чтобы поставить лайк»). Снять лайк нельзя.

У каждого сервера в `GET /games/{slug}/catalog` (во всех группах) и `GET /games/{slug}/servers` есть обязательное поле `liked` (boolean): лайкнул ли сервер текущий пользователь. Пользователь определяется cookie `site_session` или Bearer-токеном, как у новостей; гость и недействительная (просроченная, отозванная) cookie дают `false`, а недействительный или чужой (например, админский) Bearer-токен — `401 invalid_token`, как у всего API. Каталог кешируется для всех одинаково, `liked` добавляется после чтения кеша, поэтому серверному рендеру нужно передавать cookie посетителя. Одного сервера по отдельности публичный API не отдаёт. У новостей признак устроен так же (см. ниже).

### Новости

`GET /api/v1/news?page=1` — опубликованные, новые сверху (с `&game={slug}` — только новости этой игры; нет игры, она выключена или slug не по формату — `404 not_found`): `title`, `short_description`, `image_url`, `likes_count`, `published_at`, `modified_at`, `game`, `liked`. Текста (`content`) в списке нет, он только в `GET /api/v1/news/{id}`. `modified_at` — ISO 8601 с поясом, как `published_at`: момент последней правки видимого содержимого (заголовок, краткое описание, текст на любом языке, картинка), но не раньше публикации; у новости без правок равен `published_at`. Лайки, мета-теги, статус и счётчик его не меняют. Дата одна на все языки. Для `dateModified` в JSON-LD, на странице её не показывают. Для вошедшего пользователя (cookie `site_session` или Bearer) `liked` показывает его лайк, для гостя и с недействительной cookie — всегда `false`.

`GET /api/v1/news/{id}` — одна новость с теми же полями, полным `content` и ссылкой на источник `source_url` (строка `http`/`https` или `null`; в списке её нет) для страницы `/{locale}/news/{id}`. `game` — игра новости `{ "id", "slug", "name", "logo_url" }` (как игра в каталоге, `name` на языке запроса) или `null`, если игры нет или она выключена; метка ведёт на страницу игры по `slug`. Ссылку на источник выводите с `rel="nofollow noopener noreferrer"` и `target="_blank"`. Черновик, запланированная или несуществующая новость — `404`.

`content` — обычный текст или HTML. Правило одно для сайта и API: текст, подходящий под `/<[a-z][\s\S]*>/i`, выводите как HTML, остальной — как обычный текст с переносами строк. HTML приходит уже очищенным: остаются абзацы, заголовки, списки, ссылки, картинки, таблицы и другая разметка текста, а скрипты, обработчики `on…`, ссылки `javascript:`, `iframe`, `svg`, `style`, `class` и `id` удалены. Если меняете правило на сайте, меняйте его и в API (`RichTextSanitizer`), иначе очистку можно обойти. То же относится к `content` страниц и блоков. Админский API отдаёт исходный текст без очистки.

HTML, который слишком дорого разбирать или который после очистки становится больше исходного в 3 с лишним раза (сотни незакрытых `b`, `i`, `font`, `a` с разными или длинными атрибутами в сотнях абзацев), API отдаёт без разметки: один `<div>` с текстом, где теги заменены пробелами. Сохранить такой текст через админку нельзя (см. «Текст новостей, страниц и блоков»), так он выглядит только у записей, сохранённых раньше.

### Статические страницы и блоки

- `GET /api/v1/pages` — все опубликованные страницы для ссылок на сайте (`slug`, `title`) в порядке создания, без пагинации. `title` на языке запроса, без перевода — на русском. Ссылка: `/{locale}/pages/{slug}`. Нет страниц — `{"data": []}`.
- `GET /api/v1/pages/{slug}` — страница (`title`, `content`), 404 для черновиков.
- `GET /api/v1/content-blocks` — все активные блоки (`code`, `title`, `content`, `image_url`, `position`). Нужный блок берите по `code`, о кодах договоритесь с администрацией сайта. Блок описания игры `seo_game_…` приходит, только если игра с таким адресом есть и включена (T-138).

### SEO

`GET /api/v1/seo?page=home|news|game|chronicle|news_item` (для `game` добавьте `&slug=...`, для `chronicle` — `&slug=...&chronicle=...&list_page=...`, для `news` — по желанию `&list_page=...`, для `news_item` — `&id=...`; со `list_page` ≥ 2 у `chronicle` и `news` `meta_title` и `og_title` получают « — страница N» / « — page N», `canonical_url` ведёт на саму страницу (`/{язык}/news?page=N`, даже при ручном canonical), `alternates` и `og_locale_alternates` пустые; `list_page` 1 или без него — прежний ответ; для `rate_group` — `&slug=...&rate_group=...&list_page=...` с теми же правилами страниц 2+, для `new_servers` — `&slug=...`, см. «Страницы групп рейтов и открытий») → `meta_title`, `meta_description`, `meta_keywords`, `h1`, `canonical_url`, `robots`, `og_title`, `og_description`, `og_image_url`, `og_image_width`, `og_image_height`, `site_name`, `og_locale`, `og_locale_alternates`, `alternates`.

```html
<title>{meta_title}</title>
<meta name="description" content="{meta_description}">
<meta name="keywords" content="{meta_keywords}">
<meta name="robots" content="{robots}">
<link rel="canonical" href="{canonical_url}">
<!-- для каждого alternates[i]: -->
<link rel="alternate" hreflang="{hreflang}" href="{url}">
<meta property="og:type" content="website">  <!-- article для news_item -->
<meta property="og:url" content="{canonical_url}">
<meta property="og:site_name" content="{site_name}">
<meta property="og:locale" content="{og_locale}">
<!-- для каждого og_locale_alternates[i]: -->
<meta property="og:locale:alternate" content="{locale}">
<meta property="og:title" content="{og_title}">
<meta property="og:description" content="{og_description}">
<meta property="og:image" content="{og_image_url}">
<meta property="og:image:width" content="{og_image_width}">
<meta property="og:image:height" content="{og_image_height}">
<meta name="twitter:card" content="summary_large_image">  <!-- summary, если og_image_url = null -->
<meta name="twitter:image" content="{og_image_url}">
```

`og_image_url` — уже выбранная картинка, абсолютный адрес: своя картинка из SEO-раздела (у новости — картинка новости), иначе общая картинка из настроек (`og_image` в `/admin/settings`); логотип игры в `og_image_url` не попадает (T-124). Размеры — из медиатеки, `null` только когда нет картинки. `site_name` — название сайта на языке запроса, иначе на русском. `og_locale` — `ru_RU` или `en_US` по языку запроса; `og_locale_alternates` — другие языки страницы из `alternates`.

У страницы новости (`news_item`) `meta_title`, `meta_description` и `meta_keywords` всегда заполнены: это значение из админки на языке запроса, а если его нет — собранное из новости. `og_title` и `og_description` равны `meta_title` и `meta_description`, `h1` — полный заголовок новости, `og_image_url` — картинка новости. Значения — обычный текст: экранируйте их при выводе, не вставляйте как HTML. Неопубликованная новость — `404`. Перевод новости есть, если на языке заполнены заголовок и текст. Без перевода страница `/en/news/{id}` открывается на русском, `canonical_url` указывает на русскую страницу, а в `alternates` нет `en` (остаются `ru` и `x-default`); в sitemap такого английского адреса тоже нет. Выводите `canonical_url` и `alternates` как пришли, ничего не достраивайте.

Пустые (`null`) поля не выводите. `h1` — заголовок страницы. canonical и hreflang появляются, когда администратор задал адрес сайта в настройках.

Страница игры индексируется (`robots` — ручное значение или `index,follow`, обе языковые версии в sitemap), если у игры есть видимые серверы или одновременно описание `seo_game_…` на всех языках и хотя бы одна опубликованная новость. Иначе `robots` всегда `noindex,follow` и страницы нет в sitemap (T-118).

`sitemap.xml` и `robots.txt` сайта отдаёт бэкенд (`/api/v1/seo/sitemap.xml`, `/api/v1/seo/robots.txt`) — проксируйте их на корень домена (примеры в разделе 3) и отдавайте как есть. В стандартном `robots.txt` есть строки `Clean-param` для `/{язык}/games/`: `search`, `sort`, `order`, ключи фильтров активных игр и `utm_*`, без `page` (T-124). Если страница игры начнёт читать новый GET-параметр, не являющийся фильтром шаблона, сообщите бэкенду. `lastmod` в sitemap у игры — последнее изменение игры, её новостей или видимых серверов, у хроники и группы рейтов — видимых серверов страницы или её ручного SEO, у страницы открытий — ещё и начало текущих суток по Москве. Пустые страницы групп и открытий в sitemap не попадают.

У страниц групп рейтов и открытий `meta_title`, `meta_description` и `h1` всегда заполнены: ручное значение из админки, иначе текст по умолчанию. `meta_keywords` по умолчанию `null`. Пустая страница — всегда `robots: noindex,follow`.

### Регистрация и вход пользователя

| Действие | Запрос |
|---|---|
| Регистрация | `POST /api/v1/auth/register` `{email, password}` (пароль от 8 символов) |
| Вход | `POST /api/v1/auth/session` `{email, password}` → `204` и cookie (без браузера — `POST /api/v1/auth/login`) |
| Текущий пользователь | `GET /api/v1/auth/session` → `user` или `null` (`GET /api/v1/auth/me` отвечает гостю `401`) |
| Выход | `DELETE /api/v1/auth/session` (без браузера — `POST /api/v1/auth/logout`) |
| Смена пароля | `POST /api/v1/auth/password` `{current_password, new_password}` — остальные сессии завершаются, текущая действует, ссылки восстановления пароля перестают работать |
| Запрос ссылки восстановления | `POST /api/v1/auth/password-reset` `{email}` → всегда `202` `{"data":{"accepted":true}}` |
| Новый пароль по ссылке | `POST /api/v1/auth/password-reset/confirm` `{token, password}` → `200` `{"data":{"password_changed":true}}` |

Подробности о cookie и защите от подделки — в разделе 4, «Авторизация».

#### Восстановление пароля

- Запрос ссылки отвечает одинаково (код, тело, заголовки) для любого email: письмо получает только активный посетитель. Письмо уходит на языке `Accept-Language` со ссылкой `{site_url}/{locale}/reset-password#token=<64 hex>`, ссылка действует 60 минут, один раз, и только из последнего письма. Если адрес сайта в настройках не задан, письма нет, ответ тот же.
- Страница `/{locale}/reset-password` читает `token` из фрагмента адреса, сразу убирает фрагмент (`history.replaceState`) и передаёт токен в `confirm`. Без токена — сразу состояние «Ссылка недействительна», API не вызывается.
- `confirm`: `422 validation_failed` с полем `password` — те же правила и тексты, что у `password` при регистрации, ссылка остаётся рабочей; `422 invalid_reset_token` или `validation_failed` с полем `token` — «Ссылка недействительна». После успеха все сессии посетителя (cookie и Bearer) завершены, cookie `site_session` удалена, входа нет.
- Лимиты (`429` + `Retry-After`): запрос ссылки — 10 в час с IP и 3 в час на email; `confirm` — 10 в минуту с IP. Оба ответа с `Cache-Control: no-store`.
- SEO страниц: `GET /api/v1/seo?page=forgot_password` и `?page=reset_password` — `robots` всегда `noindex,follow`, в sitemap и в админке SEO этих страниц нет.

### Обратная связь

`POST /api/v1/feedback` `{email, subject, message, website}` → `202`.

`website` — **поле-ловушка для ботов**: выведите обычный текстовый input, скрытый от людей (не `type="hidden"`), и отправляйте его значение как есть. Люди оставляют его пустым; если поле заполнено, бэкенд отвечает так же, но обращение не сохраняет.

```html
<input name="website" tabindex="-1" autocomplete="off" aria-hidden="true"
       style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
```

---

## 6. Админ-панель

Все эндпоинты — под `/api/v1/admin/`, вход администратора: cookie `admin_session` (изменяющие запросы с `X-CSRF-Protection: 1`) или Bearer. Полный список с полями — в Swagger UI (раздел «Admin: …»).

Все ответы `/api/v1/admin/…`, включая ошибки (`401`, `403`, `404`, `422` и другие), отдаются с `Cache-Control: no-store`: браузер и прокси их не сохраняют. Кешировать их на стороне клиента или прокси тоже не нужно. Публичный API (`/api/v1/…` вне `admin`) это не затрагивает.

| Раздел | Эндпоинты | Роль |
|---|---|---|
| Вход | `POST auth/login`, `POST auth/logout`, `GET auth/me` (там `role`) | — |
| Dashboard | `GET dashboard` (для Editor `users` = `null`) | Editor |
| Игры | `games` | Editor |
| Шаблоны характеристик | `attribute-templates` | Editor |
| Серверы | `servers` (удаления нет — `is_active: false`) | Editor |
| Группы каталога | `server-groups` | Editor |
| Размещения (слоты) | `placements`, `POST placements/{id}/disable`, `/enable` | Editor |
| Новости | `news` | Editor |
| Картинки | `media` | Editor |
| Страницы и блоки | `pages`, `content-blocks` | Editor |
| SEO | `seo` (`PUT` создаёт или заменяет SEO страницы) | Editor |
| Обратная связь | `feedback`, `PUT feedback/{id}/status`, `POST feedback/{id}/comments` | Editor |
| Настройки, сброс кеша | `settings`, `POST cache/clear` | Administrator |
| Администраторы | `admins` | Administrator |
| Пользователи | `users`, `POST users/{id}/block`, `/unblock` | Administrator |
| Журнал действий | `action-log` | Administrator |
| Сбор контента (T-165) | `content-collection`, `POST content-collection/enable`, `/disable`, `POST content-collection/sections/{code}/enable`, `/disable`, `content-collection/runs`, `content-collection/runs/{id}` | Administrator |

Пункты меню для Editor скрывайте по `role` из `auth/me`; бэкенд всё равно ответит `403`.

### Сбор контента (T-165)

Разделы сбора, их названия (`name`) и тексты причин (`reason_text`) приходят из API: экран не хранит список разделов и не переводит коды причин. Статусы запуска, раздела и записи — закрытые наборы (`running`, `ok`, `partial`, `failed`, `skipped`, `abandoned`; `pending`, `running`, `ok`, `skipped`, `failed`, `disabled`; `added`, `skipped`). Даты — UTC, показывайте по Москве. Переключатели — `POST` без тела, ответ — состояние экрана целиком. `title`, `subtitle`, `source_url` и `detail` записей приходят из внешнего источника: выводите только как текст, ссылкой делайте только `http(s)`. `entity.admin_path` — путь экрана админки (для сервера `/admin/servers?id={id}`). Полное описание — документ `contract` тикета T-165.

### Картинки

1. `POST /api/v1/admin/media` — `multipart/form-data`, поле `file` (JPEG, PNG, WebP до 5 МБ) → `{ id, url, width, height, ... }`.
2. Передайте `id` в `logo_id` (игра, сервер), `image_id` (новость, блок) или `og_image_id` (SEO; общая картинка для соцсетей в `PUT settings` — только JPEG или PNG, иначе `422 unsupported_og_image_type`). `null` — убрать картинку.
3. Старую картинку при замене можно удалить `DELETE /media/{id}`; занятую удалить нельзя (`409 media_in_use`).

### Форма сервера

`GET servers/{id}` возвращает данные в том же формате, что принимает `PUT` — форму можно заполнять ответом и отправлять обратно:

- `template_id` — шаблон характеристик игры (`GET attribute-templates?game_id=`);
- `attributes: [{key, value}]` — значения полей шаблона. Тип значения по полю шаблона: `text` → `{"ru": "...", "en": "..."}`, `number` → число, `boolean`, `date` → `"Y-m-d"`, `select` → код варианта, `multi_select` → массив кодов;
- `custom_attributes: [{key, type, label, value, position}]` — свои поля сервера вне шаблона (`text`, `number`, `boolean`, `date`);
- `opening_date` (`Y-m-d`) и `opening_time` (`HH:MM`, `00:00`–`23:59`) — дата и время открытия по Москве. Задаются и очищаются вместе: дата без времени — `422 validation_failed` с `violations[].field` = `opening_time`, время без даты — с `opening_date`. Пустое значение передавайте как `null`, не `""` (пустая строка — тоже `422`).
- `url` — адрес сервера, обязательный, до 2048 символов. Для ссылки допускаются только схемы `http` и `https` (регистр не важен), иначе `422 validation_failed` с `violations[].field` = `url` (`javascript:`, `data:`, `vbscript:`, `file:`, `ftp:`, `mailto:` и т. п., в том числе с пробелами или управляющими символами в начале). Протокол-относительный адрес (`//host`, а также `\\host`, `/\host`, `\/host`, в том числе с пробелами, табами и управляющими символами перед ним или внутри) тоже даёт `422`: браузер откроет его как внешний хост. Адрес без схемы и вид `host.example.com:25565` или `1.2.3.4:7777` принимаются как раньше. Ссылкой на сайте становится только абсолютный адрес `http://` или `https://`; адрес без схемы и `ip:port` показывайте текстом, не как `href` (иначе браузер сочтёт его относительной ссылкой). Уже сохранённые адреса не менялись: при выводе `href` всё равно не доверяйте значению вслепую.

Ошибки значений — `422 invalid_attributes`, `violations[].field` = `attributes.{key}`.

### Текст новостей, страниц и блоков

`content` в `news`, `pages` и `content-blocks` — до 100 000 символов на язык, обычный текст или HTML. HTML с очень сложной разметкой (сотни незакрытых тегов форматирования с разными или длинными атрибутами, больше примерно 1300 абзацев с незакрытыми `b` и `i`) сайт не может показать с разметкой, поэтому `POST` и `PUT` отвечают `422 validation_failed` с `violations[].field` = `content.ru` или `content.en`. Покажите сообщение у поля: редактору нужно закрыть теги или убрать часть форматирования. Тексты из Word и визуальных редакторов, в том числе с незакрытыми `b` и `i`, принимаются.

### SEO страницы хроники

`PUT seo` с `page: "chronicle"`, `game_id` и `chronicle` (код хроники, до 43 символов). Кроме обычных SEO-полей принимает `text_title` и `text`: `{"ru": "...", "en": "..."}` или `null`, обычный текст, не HTML. Для других страниц `chronicle`, `text_title` и `text` не передавайте или передавайте `null`, иначе `422 invalid_seo_page`. `PUT` заменяет запись целиком.

Коды хроник для формы берите из `GET attribute-templates?game_id=`: варианты поля `chronicles` с `filterable: true`. Если у игры нет такой хроники — `422 unknown_chronicle`. Если хронику убрали из шаблона, её запись остаётся в списке, и её можно удалить. Фильтр списка: `GET seo?page_type=chronicle`.

Варианты `rates` и `new-servers` поля `chronicles` в шаблоне сохранить нельзя: это адреса других страниц (`422 reserved_chronicle_code`, `violations[].field` = `fields[i].options[j].value`).

### SEO страниц групп рейтов и открытий (T-122)

`PUT seo` с `page: "rate_group"`, `game_id` и `rate_group` (код группы: `x1`, `x2-x10`, `x11-x100`, `x101-x9999`, `x10k-plus`) или `page: "new_servers"` и `game_id`. Игра — только Lineage 2 (`lineage-2`). Как у хроник, принимаются `text_title` и `text`; `PUT` заменяет запись целиком. Пустые `meta_title`, `meta_description`, `h1` на сайте заменяются текстами по умолчанию; `text_title` и `text` не генерируются.

Ошибки: `422 invalid_seo_page` — нет `game_id`, игра не Lineage 2, `rate_group` не передан для `rate_group` или передан для другой страницы; `422 unknown_rate_group` — нет такой группы; `422 validation_failed` — `rate_group` не по формату или длиннее 16. В ответах всех записей есть поле `rate_group` (у других страниц `null`). Фильтр списка: `GET seo?page_type=rate_group` или `new_servers`. Коды групп для формы — список выше или `GET /api/v1/games/lineage-2/landing-pages`.

### SEO новости

В `news` дополнительно: `game_id` (положительное число или `null` — игра новости; неизвестная игра — `404 not_found`, выключенную выбрать можно) и `source_url` (`http`/`https`, до 2048 символов; пустая строка = `null`; иначе `422 validation_failed`, поле `source_url`). Ответы админки содержат `game_id`, `game` (`{ "id", "slug", "name" }`, `name` на русском; игра показывается и выключенной) и `source_url`. `PUT` заменяет новость целиком: не переданные `game_id` и `source_url` сбросятся в `null`, поэтому отправляйте оба поля из загруженной записи.

Поля `meta_title` (до 255 символов), `meta_description` и `meta_keywords` (до 500) в `news`: `{"ru": "...", "en": "..."}` или `null`. Можно заполнить любой один язык; `null`, пустая строка и пробелы — «сформировать автоматически». Ответ содержит только ручные значения. `PUT` заменяет новость целиком: не переданное поле очистится, поэтому отправляйте все три.

Лимиты длины локализованных полей админки (на каждый язык, в символах; больше — `422 validation_failed`, `violations[].field` вида `name.ru` или `meta_title.en`): названия и заголовки (`name` игры, `title` группы, страницы и блока, `label` характеристик и вариантов, `site_name`, в SEO `meta_title`, `h1`, `og_title`, `text_title`, в настройках `default_meta_title`) — до 255; `meta_description`, `og_description`, `meta_keywords` (SEO и `default_meta_description`) — до 500. Тексты (`content`, `description`, `short_description`, SEO `text`) этими лимитами не ограничены. Уже сохранённые значения не менялись.

### Группы каталога

`sort_mode` — порядок обычных серверов в блоке: `created_at` (по дате добавления, новые выше; по умолчанию), `opening_date_asc` (по дате открытия, сначала ближайшие), `opening_date_desc` (по дате открытия, сначала недавно открывшиеся), `likes_count_desc` (по лайкам, сначала больше). В режимах по дате открытия серверы одного дня идут по времени в том же направлении, сервер без времени — после них. `PUT` заменяет группу целиком: если не передать `sort_mode`, он сбросится в `created_at`.

`display_mode` — вид блока на странице игры: `list` (по умолчанию) или `cards` («карточки с описанием»). Другое значение, `null` и пустая строка — 422. `PUT` без `display_mode` сбросит вид в `list`, поэтому админка отправляет его всегда.

### Размещения

В ответах размещений `group` содержит `id`, `code` и `title` со всеми переводами — для списка в админке берите `title`.

Сервер попадает в блок каталога только через размещение: `POST placements` `{server_id, group_id, type, position, starts_at, expires_at}`. `premium` требует `position`, `standard` — без позиции. Истёкшие размещения бэкенд отключает сам раз в минуту; продлить — `PUT placements/{id}` с новым `expires_at`, затем `POST .../enable`.

---

## 7. Чек-лист перед стартом

- [ ] Бэкенд поднят, Swagger UI открывается.
- [ ] Создан администратор, в админке заведены игра, группа, сервер и размещение — иначе каталог пустой.
- [ ] В настройках (`PUT /admin/settings`) задан `site_url` — иначе нет canonical, hreflang и sitemap.
- [ ] Прокси `/api` и `/uploads` настроен в dev-сервере.
- [ ] Типы сгенерированы из `docs/openapi.json`.
- [ ] Каждый запрос отправляет `Accept-Language`.

Вопросы по API — к бэкенд-разработчику. Если чего-то не хватает в ответах, не вычисляйте это на фронте: попросите добавить в API.
