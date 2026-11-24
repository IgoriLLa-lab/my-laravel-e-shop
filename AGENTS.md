# my-laravel-e-shop

Интернет-магазин на Laravel 11: каталог, корзина, заказы и подписка на товар. Админка — Filament.

## Стек

PHP 8.2, Laravel 11, Filament 3, Breeze (веб-сессия), Passport и свой JWT (`lcobucci/jwt`) для API. База по умолчанию — sqlite (`database/database.sqlite`). Локали: `lang/ru`, `lang/en`.

## Поведение

Веб-маршруты в `routes/web.php`: витрина по коду категории (`/{category}/{product}`), корзина, оформление заказа, профиль, смена локали, подписка на товар.

API в `routes/api.php`: логин и обновление JWT, каталог и корзина под `auth:jwt`. Описание контракта — `resources/openapi/v1.yaml`. `GET /api/catalog` сейчас не работает: `CatalogController` ссылается на отсутствующий `CatalogViewModel`.

Админка: `/admin`. Ресурсы Filament — товары и заказы.

Модели: `User`, `Category`, `Product`, `Order`, `Subscription`. Сидер создаёт пользователя `test@example.com` и товары в пяти категориях.

## Документация каталога

Плагин `plugins/catalog-docs` не меняет код магазина. MCP `mcp/catalog` читает таблицы `categories` и `products`.

Документ `docs/catalog.md` собирает субагент `catalog-writer`. Он применяет скиллы `read-catalog` и `write-catalog-doc`. Точка входа — скилл `document-catalog`: он только передаёт запрос субагенту. Для Cursor те же файлы подключены из `.cursor/agents` и `.cursor/skills`.
