# kilyakus/vyiiw-package-translate

Переводы полей моделей для Yii2: вкладки языков в форме, поведение сохранения
и таблица `translatetext`.

Ноль зависимостей на старый набор `kilyakus/*`. Всё, что нужно от виджетов,
берётся из [`kilyakus/vyiiw`](https://github.com/Kilyakus/vyiiw).

---

## Установка

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/Kilyakus/vyiiw" },
        { "type": "vcs", "url": "https://github.com/Kilyakus/vyiiw-package-translate" }
    ]
}
```

```bash
composer require kilyakus/vyiiw-package-translate:dev-master
```

Пакетов нет на Packagist (у `kilyakus/*` ноль версий), поэтому репозиторий
подключается как `vcs` — зависимость `kilyakus/vyiiw` подтянется оттуда же.

### Сосуществование со старым пакетом

Переименование не косметическое: вместе с именем пакета изменён и
PHP-пространство имён — `kilyakus\package\translate\*` →
`yii\vyiiw\package\translate\*`. Поэтому **старый
`kilyakus/yii2-package-translate` и новый `kilyakus/vyiiw-package-translate`
могут стоять в одном проекте**: это разные пакеты с разными классами, ни
один файл старого не перезаписывается.

Для миграции со старого на новый:

| Что | Было | Стало |
|---|---|---|
| Пакет | `kilyakus/yii2-package-translate` | `kilyakus/vyiiw-package-translate` |
| Namespace | `kilyakus\package\translate` | `yii\vyiiw\package\translate` |
| Поведение | `…\behaviors\TranslateBehavior` | `yii\vyiiw\package\translate\behaviors\TranslateBehavior` |
| Виджет | `…\widgets\TranslateForm` | `yii\vyiiw\package\translate\widgets\TranslateForm` |
| Модель | `…\models\TranslateText` | `yii\vyiiw\package\translate\models\TranslateText` |
| Миграции | `…\migrations` | `yii\vyiiw\package\translate\migrations` |

Таблица `translatetext` у обоих одна и та же — данные переезжать не должны.

Контракт между поведением и виджетом изменился (набор переводимых полей
через `$fields`, POST из `translations[...]`), поэтому старый и новый
пакет нельзя **смешивать** в одной модели: поведение одного с виджетом
другого даст форму, которая не сохраняется.

### Миграция

Таблица `translatetext` создаётся миграцией **внутри пакета**:

```bash
php yii migrate --migrationNamespaces=yii\\vyiiw\\package\\translate\\migrations
```

Миграция в пакете, а не в приложении: иначе после `composer update` проект
остаётся без таблицы, и первое же сохранение падает на
`Table 'translatetext' doesn't exist`.

Таблица создаётся так:

| колонка | тип | назначение |
|---|---|---|
| `id` | int, PK | |
| `class` | varchar(255) | FQCN модели |
| `item_id` | int | первичный ключ записи |
| `lang` | varchar(8) | код языка |
| `name` | varchar(255) | название справочника (город, улица) |
| `title`, `h1`, `keywords` | varchar(255) | |
| `short`, `text`, `description` | text | |
| `created_at`, `updated_at` | int | заполняются автоматически |

Индексы: `(class, item_id)` и уникальный `(class, item_id, lang)`.

---

## Использование

### Модель

```php
use yii\vyiiw\package\translate\behaviors\TranslateBehavior;

class Page extends \yii\db\ActiveRecord
{
    public function behaviors()
    {
        return [
            'translate' => [
                'class' => TranslateBehavior::class,
                'fields' => ['title', 'h1', 'short', 'text'],
            ],
        ];
    }
}
```

`fields` — единственное место, где перечисляются переводимые поля. По
умолчанию набор пакета: `title`, `h1`, `keywords`, `short`, `text`,
`description`.

### Форма

```php
use yii\vyiiw\package\translate\widgets\TranslateForm;

echo TranslateForm::widget([
    'model' => $model,
    'fields' => ['title', 'h1', 'short', 'text'],
]);
```

Виджет рисует вкладки по языкам. Список языков берётся так:

1. `Yii::$app->urlManager->languages` — если стоит
   `kilyakus/yii2-component-urlmanager`;
2. `Yii::$app->params['languages']`;
3. `Yii::$app->language`.

Языки можно задавать и списком, и картой:

```php
'params' => ['languages' => ['en', 'ru', 'de']],           // код = подпись
'params' => ['languages' => ['en' => 'English', 'ru' => 'Русский']],
```

Тип поля выбирается по колонке: `name`/`title`/`h1` — строка,
`keywords` — строка тегов через запятую, остальное — редактор.

### Что происходит при сохранении

1. `beforeTranslate` (события `beforeInsert`/`beforeUpdate`) вписывает
   перевод **текущего языка** в колонки модели — форма редактируется в одном
   месте, а не двумя наборами полей.
2. `afterTranslate` раскладывает присланное по строкам `translatetext`,
   по одной на язык.
3. Пустая вкладка **удаляет** строку перевода, а не хранит шесть пустых
   колонок.
4. `afterDelete` чистит переводы вместе с записью.

POST ищется в двух местах: `translations[...]` в корне запроса (так его
отдаёт виджет) и `ModelName[translations][...]` (старые шаблоны).

---

## Что изменилось относительно исходного пакета

Пакет переведён с `kilyakus/modules` на `kilyakus/vyiiw` и по дороге
исправлены дефекты, которые не давали ему работать.

**Зависимости.** `kilyakus\modules\components\ActiveRecord` →
`yii\vyiiw\components\ActiveRecord`, `kilyakus\validator\escape\EscapeValidator`
→ `yii\vyiiw\validators\EscapeValidator`, `kilyakus\widget\redactor\Redactor`
→ `yii\vyiiw\widgets\Redactor`, `yii\bootstrap\Tabs` (BS3) →
`yii\bootstrap5\Tabs`.

**Таблица.** `translatetext` не создавалась ничем: `TranslateText` на неё
ссылался, а миграции не было ни в одном пакете набора. Добавлена.

**Поля.** Набор из шести зашитых имён заменён на `$fields`. Модель с
колонкой `name` (страна, город, улица) перевести было нельзя: виджет рисовал
вкладки, а сохранять было нечего.

**Падение без поведения.** Виджет присваивал `$model->translations`, а это
свойство живёт только с подключённым поведением. Без него —
`UnknownPropertyException`. Теперь переводы передаются в вид напрямую.

**Флаг языка.** `kilyakus\widget\flag\Flag` заменён бейджем с кодом языка:
SVG-флаг на заголовок вкладки — лишняя зависимость, а код работает для
любой локали.

**Теги.** `yii\vyiiw\widgets\TagsInput` наследует `dosamigos\selectize`,
который на всех версиях требует `yiisoft/yii2-bootstrap` (BS3). В проекте
Bootstrap 5 — второй бутстрап не подключается. Поле `keywords` стало
обычной строкой через запятую; формат хранения тот же.

**Время.** `created_at`/`updated_at` объявлены в миграции, но не
заполнялись — добавлен `TimestampBehavior`.

**HTML.** `HtmlPurifier` не значился в зависимостях и на чистой установке
давал `Class not found`. Теперь очистка включается, только если пакет
установлен (`suggest` в composer.json).

---

## Ограничения

- `class` в `translatetext` — FQCN модели. Переименование класса осиротит
  переводы: нужен `UPDATE translatetext SET class = '…'`.
- `item_id` — целое. Составной первичный ключ модели не поддерживается.
- Переводы не индексируются поиском: `translatetext` ищется только по
  паре `class` + `item_id`.
