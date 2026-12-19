# ftdsk Lightroom Classic Plugin

## Установка (macOS и Windows)

1. Скачайте/откройте папку `integrations/lightroom/ftdsk.lrplugin`.
2. В Lightroom Classic откройте **File → Plug-in Manager…** (`Файл → Диспетчер внешних модулей`).
3. Нажмите **Add** (`Добавить`), выберите папку `ftdsk.lrplugin` и нажмите **Done**.
4. На левой панели **Publish Services** (`Службы публикации`) нажмите **+** → **ftdsk** (или кликните `ftdsk` → **Set Up…**).

## Проверить за 5 минут (Mac + локальный ftdsk)

1. Запустите локальный ftdsk: `make up` (сайт откроется на `http://localhost:8000`).
2. Создайте аккаунт с `ftdsk+`: `make invite ARGS="--slug=jonas --plan=plus"` и перейдите по выданной ссылке.
3. Откройте `http://localhost:8000/app/lightroom`, создайте токен (например `Mac LR`) и скопируйте его.
4. В Lightroom Classic откройте настройки Publish Service **ftdsk**:
   - **Server URL**: `http://localhost:8000`
   - **API Token**: вставьте токен
   - Нажмите **Test Connection** → ниже появится строка с email, `ftdsk+ active` и лимитом (`max 25.0 MB` и т.п.). Нажмите **Save**.
5. Создайте внутри службы **ftdsk** коллекцию (например `Test Wedding`), добавьте 2–3 фото (одно можно с выключенным ограничением размера > лимита, чтобы проверить пропуск) и нажмите **Publish**:
   - Ожидается: в ftdsk создана галерея `Test Wedding`, загружены фото в пределах лимита (JPEG 92, sRGB, без GPS), по файлу больше лимита показано окно со списком пропущенных.
6. Отредактируйте одно опубликованное фото (например, кадрирование/экспозицию) и снова нажмите **Publish**:
   - Ожидается: фото перепубликовано с заменой в ftdsk (старая версия ушла в корзину, порядок в галерее сохранён, дубль не создан).
7. Проверьте логи Lightroom (`~/Library/Logs/Adobe/Lightroom/` или `ftdsk.log`): токен и query-строки presigned URL в логах не появляются.
