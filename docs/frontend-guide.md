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

Пароль команда спросит в терминале (минимум 8 символов). Вводите его интерактивно: команда выше без флага `-T`. Не передавайте пароль пайпом или через `sh -c 'printf …'` из PowerShell — кавычки и переводы строк там искажаются. Забытый пароль администратора меняет другой администратор: `PUT /api/v1/admin/admins/{id}`.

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

// список с пагинацией (?page=1&per_page=20, максимум 100)
{ "data": [ ... ], "meta": { "page": 1, "per_page": 20, "total": 135 } }

// ошибка
{ "error": { "code": "validation_failed", "message": "Request validation failed.",
             "violations": [ { "field": "email", "message": "..." } ] } }
```

- Все поля — `snake_case`. Даты — ISO 8601 (`2026-11-27T12:00:00+00:00`), дата открытия сервера — `Y-m-d`.
- `204 No Content` — тела нет.

### Коды ошибок

| HTTP | `error.code` | Что делать |
|---|---|---|
| 401 | `unauthorized`, `invalid_token` | Нет или истёк токен — разлогинить, отправить на вход |
| 401 | `invalid_credentials` | Неверный email/пароль на форме входа |
| 403 | `account_blocked` | Пользователь заблокирован |
| 403 | `forbidden` | Не хватает роли (Editor в разделе Administrator) |
| 404 | `not_found` | |
| 409 | конфликт: `already_liked`, `email_already_registered`, `game_slug_taken`… | Показать сообщение |
| 422 | `validation_failed` + `violations` | Подсветить поля |
| 422 | бизнес-правило: `invalid_attributes`, `premium_position_required`… | Показать сообщение, у некоторых есть `violations` |
| 429 | `too_many_requests` | Заголовок `Retry-After` — через сколько секунд повторить |

`violations[].field` — путь в теле запроса: `email`, `name.ru`, `fields[0].type`, `attributes.chronicles`.

### Язык

Каждый запрос — с заголовком `Accept-Language: ru` или `en` по локали из URL. Тексты приходят на этом языке; если перевода нет — на русском. Админские эндпоинты отдают все переводы сразу: `{"ru": "...", "en": "..."}` (русский обязателен).

### Авторизация

Два независимых вида токенов, заголовок `Authorization: Bearer <token>`:

| Кто | Вход | Срок | Чем пользуется |
|---|---|---|---|
| Пользователь сайта | `POST /api/v1/auth/login` | 30 дней | лайки, `/auth/me`, смена пароля |
| Администратор | `POST /api/v1/admin/auth/login` | 12 часов | всё под `/api/v1/admin/` |

Токен пользователя не подходит к админке, и наоборот. Ответ входа: `{ "access_token", "token_type": "Bearer", "expires_at" }`. Регистрация (`POST /auth/register`) токен не выдаёт — после неё нужно войти.

Лимиты: вход — 5 попыток в минуту, регистрация — 10 в час, лайки — 30 в минуту, обратная связь — 5 в час (с одного IP).

### Пример клиента

```ts
// src/api/client.ts
import createClient from 'openapi-fetch';
import type { paths } from './schema';

export function apiClient(locale: 'ru' | 'en', token?: string) {
  return createClient<paths>({
    baseUrl: '', // в браузере — через прокси; на SSR — process.env.API_ORIGIN
    headers: {
      'Accept-Language': locale,
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
  });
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
  "groups": [
    { "id": 1, "code": "upcoming", "title": "Скоро откроются",
      "servers": [
        { "placement_type": "premium", "position": 1,
          "server": { "id": 3526, "name": "Scryde", "url": "https://...", "logo_url": null,
                      "description": "...", "likes_count": 250, "online": 1200, "max_online": 3000,
                      "opening_date": "2026-11-27",
                      "attributes": [
                        { "key": "rates", "type": "text", "label": "Рейты", "value": "x5", "value_label": null },
                        { "key": "chronicles", "type": "select", "label": "Хроники", "value": "high-five", "value_label": "High Five" }
                      ] } }
      ] }
  ] } }
```

**Характеристики** выводятся универсальным циклом по `attributes` — набор полей у каждой игры свой. Что показывать:

| `type` | Показать |
|---|---|
| `text` | `value` (строка на языке запроса) |
| `number`, `date` | `value` |
| `boolean` | `value` → «Да/Нет» |
| `select` | `value_label` (`value` — системный код) |
| `multi_select` | `value_label` — массив подписей |

`premium` в `placement_type` — повод выделить карточку визуально.

### Фильтры и поиск

1. `GET /api/v1/games/{slug}/filters` — какие фильтры есть: `key`, `type` (`select`, `multi_select`, `boolean`), `label`, `options[{value, label}]`.
2. `GET /api/v1/games/{slug}/servers?{key}={value}&...` — серверы с фильтрами:
   - несколько значений одного фильтра через запятую — «или»: `chronicles=high-five,interlude`;
   - разные фильтры — «и»: `chronicles=interlude&modes=pvp`;
   - boolean: `pvp=true`;
   - `search` — по названию, `sort` (`created_at`, `opening_date`, `likes_count`, `online`, `name`), `order` (`asc`/`desc`), `page`, `per_page`.

   Неизвестный фильтр или значение — `422 invalid_filters`. Отправляйте только то, что пришло из `/filters`.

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
3. Номер страницы из адреса — целое от 1 до 2147483647, иначе считайте его первой страницей. Передавайте его в `/servers` как `page`, в `/seo` как `list_page`.
4. `servers_count: 0` — хроника пустая: покажите сообщение. `robots` из `/seo` будет `noindex,follow`.

### Лайки

`POST /api/v1/servers/{id}/like` и `POST /api/v1/news/{id}/like` — только с токеном пользователя. Ответ: `{ "likes_count": 251, "liked": true }`. Повторный лайк — `409 already_liked`, без токена — `401` (покажите «войдите, чтобы поставить лайк»). Снять лайк нельзя.

Каталог кешируется для всех одинаково, поэтому в карточках серверов признака «я уже лайкнул» нет. У новостей он есть (см. ниже).

### Новости

`GET /api/v1/news?page=1` — опубликованные, новые сверху: `title`, `short_description`, `content`, `image_url`, `likes_count`, `published_at`, `liked`. С токеном пользователя `liked` показывает его лайк, без токена — всегда `false`.

`GET /api/v1/news/{id}` — одна новость с теми же полями для страницы `/{locale}/news/{id}`. Черновик, запланированная или несуществующая новость — `404`.

`content` — обычный текст или HTML. Правило одно для сайта и API: текст, подходящий под `/<[a-z][\s\S]*>/i`, выводите как HTML, остальной — как обычный текст с переносами строк. HTML приходит уже очищенным: остаются абзацы, заголовки, списки, ссылки, картинки, таблицы и другая разметка текста, а скрипты, обработчики `on…`, ссылки `javascript:`, `iframe`, `svg`, `style`, `class` и `id` удалены. Если меняете правило на сайте, меняйте его и в API (`RichTextSanitizer`), иначе очистку можно обойти. То же относится к `content` страниц и блоков. Админский API отдаёт исходный текст без очистки.

### Статические страницы и блоки

- `GET /api/v1/pages/{slug}` — страница (`title`, `content`), 404 для черновиков.
- `GET /api/v1/content-blocks` — все активные блоки (`code`, `title`, `content`, `image_url`, `position`). Нужный блок берите по `code`, о кодах договоритесь с администрацией сайта.

### SEO

`GET /api/v1/seo?page=home|news|game|chronicle|news_item` (для `game` добавьте `&slug=...`, для `chronicle` — `&slug=...&chronicle=...&list_page=...`, для `news_item` — `&id=...`) → `meta_title`, `meta_description`, `meta_keywords`, `h1`, `canonical_url`, `robots`, `og_title`, `og_description`, `og_image_url`, `alternates`.

```html
<title>{meta_title}</title>
<meta name="description" content="{meta_description}">
<meta name="keywords" content="{meta_keywords}">
<meta name="robots" content="{robots}">
<link rel="canonical" href="{canonical_url}">
<!-- для каждого alternates[i]: -->
<link rel="alternate" hreflang="{hreflang}" href="{url}">
<meta property="og:title" content="{og_title}">
<meta property="og:description" content="{og_description}">
<meta property="og:image" content="{og_image_url}">
```

У страницы новости (`news_item`) `meta_title`, `meta_description` и `meta_keywords` всегда заполнены: это значение из админки на языке запроса, а если его нет — собранное из новости. `og_title` и `og_description` равны `meta_title` и `meta_description`, `h1` — полный заголовок новости, `og_image_url` — картинка новости. Значения — обычный текст: экранируйте их при выводе, не вставляйте как HTML. Неопубликованная новость — `404`.

Пустые (`null`) поля не выводите. `h1` — заголовок страницы. canonical и hreflang появляются, когда администратор задал адрес сайта в настройках.

`sitemap.xml` и `robots.txt` сайта отдаёт бэкенд (`/api/v1/seo/sitemap.xml`, `/api/v1/seo/robots.txt`) — проксируйте их на корень домена (примеры в разделе 3).

### Регистрация и вход пользователя

| Действие | Запрос |
|---|---|
| Регистрация | `POST /api/v1/auth/register` `{email, password}` (пароль от 8 символов) |
| Вход | `POST /api/v1/auth/login` `{email, password}` |
| Текущий пользователь | `GET /api/v1/auth/me` |
| Выход | `POST /api/v1/auth/logout` |
| Смена пароля | `POST /api/v1/auth/password` `{current_password, new_password}` — остальные сессии завершаются |

Восстановления пароля пока нет.

### Обратная связь

`POST /api/v1/feedback` `{email, subject, message, website}` → `202`.

`website` — **поле-ловушка для ботов**: выведите обычный текстовый input, скрытый от людей (не `type="hidden"`), и отправляйте его значение как есть. Люди оставляют его пустым; если поле заполнено, бэкенд отвечает так же, но обращение не сохраняет.

```html
<input name="website" tabindex="-1" autocomplete="off" aria-hidden="true"
       style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
```

---

## 6. Админ-панель

Все эндпоинты — под `/api/v1/admin/`, токен администратора. Полный список с полями — в Swagger UI (раздел «Admin: …»).

| Раздел | Эндпоинты | Роль |
|---|---|---|
| Вход | `POST auth/login`, `POST auth/logout`, `GET auth/me` (там `role`) | — |
| Dashboard | `GET dashboard` | Editor |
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

Пункты меню для Editor скрывайте по `role` из `auth/me`; бэкенд всё равно ответит `403`.

### Картинки

1. `POST /api/v1/admin/media` — `multipart/form-data`, поле `file` (JPEG, PNG, WebP до 5 МБ) → `{ id, url, width, height, ... }`.
2. Передайте `id` в `logo_id` (игра, сервер), `image_id` (новость, блок) или `og_image_id` (SEO). `null` — убрать картинку.
3. Старую картинку при замене можно удалить `DELETE /media/{id}`; занятую удалить нельзя (`409 media_in_use`).

### Форма сервера

`GET servers/{id}` возвращает данные в том же формате, что принимает `PUT` — форму можно заполнять ответом и отправлять обратно:

- `template_id` — шаблон характеристик игры (`GET attribute-templates?game_id=`);
- `attributes: [{key, value}]` — значения полей шаблона. Тип значения по полю шаблона: `text` → `{"ru": "...", "en": "..."}`, `number` → число, `boolean`, `date` → `"Y-m-d"`, `select` → код варианта, `multi_select` → массив кодов;
- `custom_attributes: [{key, type, label, value, position}]` — свои поля сервера вне шаблона (`text`, `number`, `boolean`, `date`).

Ошибки значений — `422 invalid_attributes`, `violations[].field` = `attributes.{key}`.

### SEO страницы хроники

`PUT seo` с `page: "chronicle"`, `game_id` и `chronicle` (код хроники, до 43 символов). Кроме обычных SEO-полей принимает `text_title` и `text`: `{"ru": "...", "en": "..."}` или `null`, обычный текст, не HTML. Для других страниц `chronicle`, `text_title` и `text` не передавайте или передавайте `null`, иначе `422 invalid_seo_page`. `PUT` заменяет запись целиком.

Коды хроник для формы берите из `GET attribute-templates?game_id=`: варианты поля `chronicles` с `filterable: true`. Если у игры нет такой хроники — `422 unknown_chronicle`. Если хронику убрали из шаблона, её запись остаётся в списке, и её можно удалить. Фильтр списка: `GET seo?page_type=chronicle`.

### SEO новости

Поля `meta_title` (до 255 символов), `meta_description` и `meta_keywords` (до 500) в `news`: `{"ru": "...", "en": "..."}` или `null`. Можно заполнить любой один язык; `null`, пустая строка и пробелы — «сформировать автоматически». Ответ содержит только ручные значения. `PUT` заменяет новость целиком: не переданное поле очистится, поэтому отправляйте все три.

### Группы каталога

`sort_mode` — порядок обычных серверов в блоке: `created_at` (по дате добавления, новые выше; по умолчанию), `opening_date_asc` (по дате открытия, сначала ближайшие), `opening_date_desc` (по дате открытия, сначала недавно открывшиеся), `likes_count_desc` (по лайкам, сначала больше). `PUT` заменяет группу целиком: если не передать `sort_mode`, он сбросится в `created_at`.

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
