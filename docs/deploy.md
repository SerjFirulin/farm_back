# Выкладка на сервер

Инструкция для чистого Linux VPS с Docker. Весь продукт (бэкенд, сайт, https-прокси Caddy) поднимается одной командой
`docker/prod/stack.sh up` из репозитория бэкенда. Репозитория два: бэкенд и фронтенд, на сервере они лежат рядом.

Команды ниже выполняются на сервере по SSH от обычного пользователя в группе `docker` (не от root, если можно).
`<...>` — значение, которое подставляете вы. Секреты (пароли, ключи) никуда не пересылайте и не вставляйте в чаты и тикеты.

## 1. Что нужно заранее

### Сервер

| Что | Требование |
|---|---|
| ОС | Linux на amd64: Ubuntu 22.04 / 24.04 или Debian 12. Другие дистрибутивы и arm64 не проверялись |
| Ресурсы (рекомендация, не замер) | 2 vCPU, 2 ГБ памяти, 20 ГБ диска. Сборка сайта (Next.js) и composer при 1 ГБ памяти может упасть: добавьте swap 2 ГБ |
| Docker | Docker Engine и плагин Compose v2 (`docker compose version`). Установка по официальной инструкции https://docs.docker.com/engine/install/ |
| Утилиты | `git`, `openssl`, `bash` |
| Доступ | белый (публичный) IPv4-адрес, SSH-доступ |

Проверка: `docker version`, `docker compose version`, `git --version`.

### Домен и DNS

1. Нужен домен. Сертификат https (Let's Encrypt) Caddy выпустит и будет продлевать сам.
2. Создайте у регистратора A-запись домена на публичный IPv4 сервера (если у сервера есть IPv6, добавьте и AAAA-запись, либо не добавляйте вовсе: неверная AAAA ломает выпуск сертификата).
3. Дождитесь, пока запись заработает: `getent hosts <домен>` на сервере или `nslookup <домен>` должны вернуть адрес сервера. Пока этого нет, сертификат не выпустится.

### Порты и межсетевой экран

Снаружи нужны только:

| Порт | Зачем |
|---|---|
| 22/tcp | SSH (ограничьте по возможности вашим адресом) |
| 80/tcp | выпуск сертификата и перенаправление на https |
| 443/tcp | сайт и API по https |

Порты базы, redis, php и сайта наружу не публикуются, открывать их нельзя. HTTP/3 выключен, UDP 443 не нужен.
Откройте порты и в панели хостинга, и в брандмауэре сервера, например для ufw:
`sudo ufw allow 22/tcp && sudo ufw allow 80/tcp && sudo ufw allow 443/tcp && sudo ufw enable`.
Порты 80 и 443 должны быть свободны (не запущены nginx или apache на самом сервере).

### Почта

Нужен настоящий SMTP почтового сервиса (адрес сервера, логин, пароль) и адрес отправителя на вашем домене.
Без них стек не стартует: `MAILER_DSN` и `MAILER_FROM` обязательны.

## 2. Клонирование репозиториев

Адреса репозиториев даст бизнес (рекомендуется приватный репозиторий GitHub на каждую часть). Для приватного репозитория
на сервере нужен deploy-ключ только на чтение или токен доступа.

```bash
sudo mkdir -p /opt/serversside && sudo chown "$USER": /opt/serversside
cd /opt/serversside
git clone --branch main <адрес-репозитория-бэкенда> backend
git clone --branch main <адрес-репозитория-фронтенда> frontend
```

Папки должны называться `backend` и `frontend` и лежать рядом: `stack.sh` ищет сайт в `../frontend`.
Если фронтенд лежит в другом месте, добавляйте к каждой команде `stack.sh` переменную `FRONTEND_DIR=/путь/к/frontend`.

## 3. Настройки (.env)

Два файла с секретами, в git их нет, права только владельцу.

### Бэкенд: `/opt/serversside/backend/.env.prod`

```bash
cd /opt/serversside/backend
cp .env.prod.example .env.prod
chmod 600 .env.prod
```

Заполните (комментарии к каждому значению есть в шаблоне, значения без кавычек и пробелов):

| Переменная | Что вписать |
|---|---|
| `APP_SECRET` | `openssl rand -hex 32` |
| `POSTGRES_PASSWORD` | `openssl rand -hex 24` (только буквы и цифры, пароль попадает в URL) |
| `DEFAULT_URI` | `https://<домен>` без слеша в конце |
| `MEDIA_BASE_URL` | `https://<домен>/uploads` |
| `MAILER_DSN` | `smtp://<логин>:<пароль>@<smtp-сервер>:587`, спецсимволы в логине и пароле кодируются (URL-encode) |
| `MAILER_FROM` | адрес отправителя на вашем домене |

Остальное (`POSTGRES_DB`, `POSTGRES_USER`, `FRONTEND_IP`, `API_SUBNET`, `APP_VERSION`) оставьте как в шаблоне.
`APP_ENV=prod`, `APP_DEBUG=0` и `AUTH_COOKIE_SECURE=1` заданы в compose и здесь не меняются.

Сгенерированные значения сохраните в менеджере паролей: без `POSTGRES_PASSWORD` существующую базу не открыть.
`APP_SECRET` менять после запуска нельзя без последствий: сессии и токены станут недействительными. Смена `APP_SECRET` также отзывает все доверенные устройства админки (cookie `admin_trusted_device`, T-079) и обнуляет счётчики неудачных входов. Это можно использовать как аварийный отзыв.

### Фронтенд: `/opt/serversside/frontend/.env.production`

```bash
cd /opt/serversside/frontend
cp .env.production.example .env.production
chmod 600 .env.production
```

В файле нет секретов. Обязательно задайте `SITE_ADDRESS=<домен>` (без схемы и слеша). Остальное оставьте:
`HTTP_PORT=80`, `HTTPS_PORT=443`, `HSTS_VALUE=max-age=31536000`, `API_ORIGIN=http://nginx`, `API_NETWORK=serversside_prod_api`,
`WEB_IPV4=172.30.0.10`. `WEB_IPV4` и `FRONTEND_IP` бэкенда должны совпадать.
Публичный адрес сайта для SEO (`site_url`) задаётся не здесь, а в админке (Настройки) после входа.

Проверка до запуска: нет строк `CHANGE_ME`.
`grep -n CHANGE_ME /opt/serversside/frontend/.env.production /opt/serversside/backend/.env.prod` не должен ничего выводить.

## 4. Первый запуск

```bash
cd /opt/serversside/backend
docker/prod/stack.sh up
```

Команда собирает образы (первый раз 5–10 минут), поднимает базу, redis, php, планировщик и nginx, применяет миграции,
сбрасывает кеш каталога, затем собирает и запускает сайт и Caddy. В конце печатает `Ready: https://<домен>`.
Если миграции или сборка упали, команда остановится с ошибкой: причина в её выводе, затем `docker/prod/stack.sh logs`.

Проверка:

```bash
docker/prod/stack.sh status                  # все контейнеры Up / healthy
curl -sSI https://<домен>/ru | head -n 3     # HTTP/2 200 и действующий сертификат
curl -sS  https://<домен>/api/v1/games | head -c 200
curl -sSI http://<домен>/ru | head -n 3      # 308 на https
```

Сертификат выпускается при первом обращении по домену и занимает до минуты. Если https не работает:
`docker/prod/stack.sh logs proxy` (частые причины: DNS ещё не указывает на сервер, закрыты порты 80/443, у домена лишняя AAAA-запись).
Повторные неудачные попытки упираются в лимиты Let's Encrypt, поэтому сначала исправьте причину, потом перезапускайте.

После перезагрузки сервера контейнеры поднимаются сами (`restart: unless-stopped`, Docker включён в автозапуск:
`sudo systemctl enable docker`).

## 5. Создание администратора

Пароль вводится один раз со стандартного ввода (минимум 12 символов). Чтобы он не попал в историю команд и список процессов,
не пишите его в командной строке. Вариант с вводом вручную (терминал спросит скрыто):

```bash
docker exec -it serversside-prod-php-1 php bin/console app:admin:create admin@example.com --role=administrator
```

Вариант без терминала, пароль из файла или переменной:

```bash
read -rs ADMIN_PASSWORD && printf '%s\n' "$ADMIN_PASSWORD" | docker exec -i serversside-prod-php-1 php bin/console app:admin:create admin@example.com --role=administrator; unset ADMIN_PASSWORD
```

Роль: `administrator` или `editor`. Успех: `[OK] Admin #1 admin@example.com (administrator) created.`
Строки `User Deprecated` в выводе (от doctrine/dbal) ошибкой не являются. Вход: `https://<домен>/admin`.
Если контейнер называется иначе, посмотрите `docker ps --format '{{.Names}}' | grep php`.

## 6. Обновление

Перед обновлением всегда сделайте резервную копию (раздел 7) и запишите текущие версии для отката:

```bash
cd /opt/serversside
git -C backend rev-parse HEAD  | tee -a ~/serversside-deployed.log
git -C frontend rev-parse HEAD | tee -a ~/serversside-deployed.log
```

Обновление:

```bash
cd /opt/serversside/backend  && git pull --ff-only
cd /opt/serversside/frontend && git pull --ff-only
cd /opt/serversside/backend  && docker/prod/stack.sh up
```

`up` пересобирает образы, применяет новые миграции, сбрасывает кеш каталога и пересоздаёт изменившиеся контейнеры.
Сайт может быть недоступен несколько секунд при пересоздании контейнеров. Тома с данными не затрагиваются.
Если новые файлы `.env.*.example` содержат новые обязательные переменные, `stack.sh` или compose остановятся
с сообщением, какой переменной не хватает: добавьте её в `.env.prod` или `.env.production` и повторите `up`.
`git pull --ff-only` откажет, если на сервере есть собственные правки репозитория: правок на сервере быть не должно.

Когда образы накапливаются, место можно освободить командой `docker image prune -f` (только неиспользуемые образы без тегов).
Не используйте `docker system prune --volumes` и `docker compose down -v`: они удаляют данные.

## 7. Резервные копии

Данные продукта лежат в трёх томах Docker. Контейнеры и образы собираются заново из git.

| Что | Том | Зачем |
|---|---|---|
| База данных | `serversside-prod_database_data` | все данные сайта и админки |
| Загруженные файлы | `serversside-prod_uploads` | картинки в `/uploads` |
| Сертификаты Caddy | `serversside-frontend_caddy_data` | при потере сертификат выпускается заново (лимиты Let's Encrypt), копия нужна, чтобы не упереться в них |

Том `serversside-prod_redis_data` (кеш) и `serversside-frontend_caddy_config` копировать не нужно.
Вместе с копиями храните `.env.prod` и `.env.production` в зашифрованном виде (менеджер паролей): без `POSTGRES_PASSWORD`
и `APP_SECRET` копия базы бесполезна. В обычные архивы с копиями эти файлы не кладите.

### Создание копии

Папка копий вне репозитория, права только владельцу:

```bash
mkdir -p ~/backups && chmod 700 ~/backups
cd /opt/serversside/backend
TS=$(date +%Y%m%d-%H%M%S)
BE="docker compose -p serversside-prod --env-file .env.prod -f docker-compose.prod.yml"

# база данных (формат pg_dump custom, сжатый)
$BE exec -T database sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > ~/backups/db-$TS.dump

# загруженные файлы
docker run --rm -v serversside-prod_uploads:/data:ro -v ~/backups:/backup alpine tar czf /backup/uploads-$TS.tgz -C /data .

# сертификаты Caddy
docker run --rm -v serversside-frontend_caddy_data:/data:ro -v ~/backups:/backup alpine tar czf /backup/caddy-$TS.tgz -C /data .

ls -l ~/backups | tail -n 5
```

Копия базы снимается на работающем сайте, остановка не нужна. Проверьте, что файлы не пустые.
Хотя бы раз проверьте восстановление на тестовой машине (раздел ниже): копия, которую не пробовали восстановить, копией не считается.

Регулярность: перед каждым обновлением и не реже раза в сутки (cron: `0 3 * * *` и скрипт из команд выше). Копии на самом сервере
не защищают от потери сервера: регулярно копируйте папку `~/backups` в другое место (другой сервер или объектное хранилище
по выбору бизнеса). Старые копии удаляйте только осознанно и после того, как свежая проверена.

### Восстановление базы

Данные в базе будут заменены содержимым копии. Сначала сохраните текущее состояние (команда копии выше), если база ещё жива.

```bash
cd /opt/serversside/backend
BE="docker compose -p serversside-prod --env-file .env.prod -f docker-compose.prod.yml"
$BE stop php scheduler nginx
$BE exec -T database sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner' < ~/backups/db-<метка>.dump
$BE start php scheduler nginx
$BE exec -T php php bin/console cache:pool:clear app.tagged_cache
docker/prod/stack.sh status
```

Если база повреждена полностью или сервер новый: сначала выполните разделы 2–4 (стек поднимется с пустой базой), затем восстановление как выше.
Если версия кода старее копии или новее неё, после восстановления выполните `docker/prod/stack.sh up`: он применит недостающие миграции.

### Восстановление загруженных файлов

```bash
docker run --rm -v serversside-prod_uploads:/data -v ~/backups:/backup:ro alpine sh -c 'tar xzf /backup/uploads-<метка>.tgz -C /data && chown -R 33:33 /data'
```

Владелец `33:33` (`www-data`) обязателен: иначе php не сможет сохранять новые файлы.

### Восстановление сертификатов Caddy

```bash
cd /opt/serversside/frontend
docker compose -p serversside-frontend --env-file .env.production -f compose.prod.yaml stop proxy
docker run --rm -v serversside-frontend_caddy_data:/data -v ~/backups:/backup:ro alpine sh -c 'tar xzf /backup/caddy-<метка>.tgz -C /data'
docker compose -p serversside-frontend --env-file .env.production -f compose.prod.yaml start proxy
```

Эта копия нужна не всегда: если её нет, Caddy выпустит сертификат заново.

Проверено 11 декабря 2026 на локальном prod-стеке: создание администратора через stdin, дамп базы, удаление данных,
`pg_restore` (код 0, администратор вернулся), копия и восстановление uploads (владелец 33:33), копия и распаковка тома Caddy.

## 8. Откат

Откат кода и откат данных — разные вещи. Миграции базы идут только вперёд и автоматически не откатываются.

### Откат кода (если миграций в обновлении не было или они обратимо совместимы)

Верните оба репозитория на записанные перед обновлением версии и пересоберите:

```bash
cd /opt/serversside/backend  && git checkout <хеш-бэкенда-до-обновления>
cd /opt/serversside/frontend && git checkout <хеш-фронтенда-до-обновления>
cd /opt/serversside/backend  && docker/prod/stack.sh up
```

(хеши — в `~/serversside-deployed.log`). После отката репозитории стоят в состоянии detached HEAD; чтобы вернуться
к обычным обновлениям: `git checkout main` в обоих.

### Откат вместе с базой (если обновление применило миграции и работа сломана)

1. Откатите код, как выше, но пока без `stack.sh up`.
2. Восстановите базу из копии, снятой перед обновлением (раздел «Восстановление базы»). Данные, появившиеся после этой копии
   (заказы, заявки, регистрации), будут потеряны: решение принимает бизнес.
3. `docker/prod/stack.sh up`.

### Остановка и полное удаление

- Остановить, данные сохранить: `docker/prod/stack.sh down` (тома остаются, `-v` не использовать).
- Запуск после остановки: `docker/prod/stack.sh up`.

## 9. Диагностика

| Симптом | Что смотреть |
|---|---|
| `stack.sh up` не стартует: «No .env.prod» | не созданы файлы настроек (раздел 3) |
| compose пишет `... is required` | не заполнена обязательная переменная в `.env.prod` |
| «network serversside_prod_api not found» | бэкенд не был запущен раньше сайта: запускайте только через `stack.sh up` |
| сайт открывается с предупреждением о сертификате | выпуск не завершён: `docker/prod/stack.sh logs proxy`, DNS и порты 80/443 |
| 502 на сайте | `docker/prod/stack.sh status`, `docker/prod/stack.sh logs web` и `logs php` |
| письма не уходят | `MAILER_DSN` и `MAILER_FROM`, `docker/prod/stack.sh logs scheduler` |
| порт 80/443 занят | другой веб-сервер на хосте: остановите его (`sudo ss -ltnp \| grep -E ':80\|:443'`) |

Логи: `docker/prod/stack.sh logs [proxy|web|php|nginx|scheduler|database]`.

## 10. Не проверено

- Выпуск настоящего сертификата Let's Encrypt: нужен домен на сервере. Локально проверен внутренний сертификат Caddy.
- Полная выкладка на чистый сервер, `git clone` и `git pull` с удалённого репозитория (репозитория пока нет).
- Отправка почты через настоящий SMTP.
- Отключение лишних открытых портов, настройки брандмауэра и cron-копий на реальном сервере.
- Запуск на arm64 и в дистрибутивах кроме Ubuntu/Debian.
