# Роли PostgreSQL на сервере

## Кто чем подключается

| Кто | Пользователь БД | Где пароль | Что может |
|---|---|---|---|
| `app`, `scheduler`, `worker`, `zip-worker`, `archive-worker` | `ftdsk_app` | `/srv/ftdsk/.env` | читать и менять данные; не меняет схему, не создаёт роли и базы |
| `migrate` (разовый шаг выкладки) и `postgres` | `ftdsk` (владелец) | `/srv/ftdsk/db-owner.env` | всё |

`db-owner.env` и роль приложения делает `docker/prod/deploy.sh` на первой выкладке: перед ней в `.env` лежат данные
владельца (`DB_USERNAME=ftdsk`, `DB_PASSWORD` из Bitwarden «ftdsk Postgres»). После неё пароль владельца — тот же, но
уже в `db-owner.env`, а в `.env` — новый пароль `ftdsk_app`. Его никуда переписывать не нужно.

Права роли выставляет `php artisan ftdsk:database-role` после каждой миграции. Таблицу `migrations` `ftdsk_app`
только читает.

`ftdsk:backup-env` копирует только `.env`, `db-owner.env` в копию не входит. Для восстановления он не нужен: если
файла нет (новый сервер или файл потерян), `deploy.sh` по `.env` (`DB_USERNAME=ftdsk_app`) создаёт его с новым паролем
и ставит этот пароль владельцу в базе. Дамп на выкладке тоже снимается под владельцем.

## Восстановление базы на сервере из копии

Нужны приватный ключ age (не на сервере) и файл `db/ftdsk-….dump.age` из второго хранилища. Расшифровать у себя и
залить в пустую базу под владельцем. Приложение на это время остановить.

Команды выполняются на своём компьютере в папке, где лежит `ftdsk.dump.age`; `~/age-ftdsk.key` — приватный ключ,
`SERVER` — адрес сервера.

```
age --decrypt --identity ~/age-ftdsk.key ftdsk.dump.age > ftdsk.dump && scp ftdsk.dump deploy@SERVER:/srv/ftdsk/ftdsk.dump && rm ftdsk.dump
```

```
ssh deploy@SERVER 'cd /srv/ftdsk && docker compose -p ftdsk stop caddy app scheduler worker zip-worker archive-worker && docker compose -p ftdsk exec -T postgres dropdb -U ftdsk --force ftdsk && docker compose -p ftdsk exec -T postgres createdb -U ftdsk ftdsk && docker compose -p ftdsk exec -T postgres pg_restore -U ftdsk -d ftdsk --single-transaction --no-owner --no-privileges < ftdsk.dump && rm ftdsk.dump && sh current/deploy.sh --restart'
```

`dropdb` удаляет текущую базу — выполнять только когда она потеряна или испорчена. Права роли приложения из копии не
берутся (`--no-privileges`): их заново выставляет `deploy.sh --restart`. На новом сервере сначала одна обычная выкладка,
потом восстановление.

Если цепочка оборвалась, сервисы могут остаться остановленными: исправить причину и запустить всю вторую команду ещё раз
(если `ftdsk.dump` на сервере уже удалён, нужен только `sh current/deploy.sh --restart`).
Если восстановление откладывается, убрать расшифрованный файл: `ssh deploy@SERVER 'rm /srv/ftdsk/ftdsk.dump'`.

Проверка копии без сервера (`ftdsk:check-database-dump`, README) не изменилась: локально пользователь один.
