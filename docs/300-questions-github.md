# Правки раздела «300 вопросов» через GitHub

Основной репозиторий: `numerologia-online/numerologia-online`, ветка `main`. Источник опубликованного раздела находится здесь; REG.RU обновляет GitHub Actions `Publish existing site files from main` после коммита. Прямая правка REG.RU создаёт расхождение и блокирует публикацию.

## Где менять

- Список, порядок, названия и категории 300 вопросов: `moment/questions.json`.
- Интерфейс и передача параметров: `moment/moment.js`, `moment/index.html`.
- Расчёт, отбор точек и промпт действующих категорий: `account-service/private/moment-choice25.php`, `moment-work25.php`, `moment-future25.php`, `moment-self25.php`, `moment-men25.php`, `moment-family25.php`, `moment-money25.php` и `moment-love001.php` (по соответствующей категории).
- Отдельные тексты каталога: `moment-future25-questions.json`, `moment-self25-questions.json`, `moment-money25-questions.json`, `moment-love-paid-questions.json`. Сверять заголовок вопроса по ID с `moment/questions.json`.
- Серверные входы: `moment/choice-answer.php`, `work-answer.php`, `future-answer.php`, `self-answer.php`, `owner-ai.php`; покупки и повторный доступ: `account-service/private/moment-love-paid.php`.
- Маркеры включения продаж категорий лежат рядом с серверным кодом, но включать набор следует лишь после проверки расчёта, доступа, оплаты и сохранения ответа.

## Порядок

1. Читать актуальные файлы на `main`, вносить минимальную правку по ID вопроса. Если текст вопроса дублируется в расчётном файле, обновить оба места.
2. Сохранить изменения коммитом в `main`. Workflow сам проверяет синтаксис, сверяет опубликованный файл, создаёт резервную копию и публикует только изменившиеся данные. При ошибке публикации проверить журнал, не утверждать, что сайт обновился.
3. Проверить завершение `Publish existing site files from main` со статусом `success` и строкой `SELF_PUBLISH_VERIFIED` (или `ALREADY_PUBLISHED`, если содержимое уже совпадает).

Workflow `Sync approved live sources into main` предназначен для разовой сверки сервера с GitHub; после редактирования в GitHub его запускать нельзя: он копирует серверную версию поверх неопубликованной правки. Новые файлы и категории требуют расширить белый список в `.github/workflows/publish-existing-site-files.yml` и проверить весь новый путь до продажи. Обновление GitHub Actions не расходует запросы к Cloud.ru, но общение с ChatGPT всё равно зависит от лимитов ChatGPT.
