# Публикация через ChatGPT и GitHub

Рабочий репозиторий: `numerologia-online/numerologia-online`, ветка `main`.

ChatGPT может изменить существующие файлы через подключённый GitHub. После коммита workflow
[Publish existing site files from main](../.github/workflows/publish-existing-site-files.yml)
сам публикует изменённые разрешённые файлы в REG.RU. Отдельный запуск Codex не требуется.

## Что поддерживается

- Ариэль: `moment/owner-situation.php`, `moment/owner-ai.php`, `moment/paid-save.php`.
- «300 вопросов»: `moment/questions.json`, `moment/moment.js`, `moment/index.html`,
  `account-service/private/moment-love-paid-questions.json`.
- Клуб, баланс, оплата: `club-plans.js`, `account-browser.js`, `index.html`,
  `account-service/private/club-plans.php`, `subscriptions.php`,
  `wallet-real-payment.php`, `wallet-real.php`.

Другие файлы автоматически не публикуются. Если изменение затрагивает другой файл,
сначала добавить его точный путь в проверенный список workflow и синхронизировать
его действующую версию с REG.RU. Не использовать этот список для конфигов с секретами.

## Как работать

1. Попросить ChatGPT прочитать актуальные файлы и изменить их через GitHub в `main`.
   Назвать раздел и точный результат; для нового набора вопросов указать вопросы,
   цену и условия доступа.
2. Если меняется JS, одновременно обновить версию его ссылки в файле, который его
   загружает: `account-browser.js` в `index.html`, `club-plans.js` в
   `account-browser.js`, `moment/moment.js` в `moment/index.html`.
   Браузер долго хранит JS, поэтому этот шаг обязателен.
3. Проверить завершение workflow в GitHub Actions. Успех подтверждается строкой
   `SELF_PUBLISH_VERIFIED` с именами файлов или `ALREADY_PUBLISHED`.
   При ошибке изменения не считать опубликованными. Workflow сверяет действующий
   файл с версией в истории GitHub, делает резервные копии, проверяет синтаксис
   PHP и JS, структуру JSON и чтение после публикации.
4. Проверить страницу с телефона. Для денежных операций дополнительно проверить
   реальную оплату или контрольный заказ; автоматические проверки не проводят списание.

Новый набор «300 вопросов» не появляется автоматически от одного только нового файла:
ChatGPT должна внести необходимые изменения в существующий каталог, интерфейс и
серверные правила оплаты, затем проверить их вместе. Публикация сама не создаёт
товары и цены.

Для диагностики и синхронизации существует отдельный
[Sync approved live sources into main](../.github/workflows/sync-live-publish-sources.yml).
Его не следует запускать после несохранённых правок в GitHub: он копирует
действующую версию сайта поверх выбранных исходников.
