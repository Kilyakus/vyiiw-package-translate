<?php
namespace yii\vyiiw\package\translate\behaviors;

use Yii;
use yii\db\ActiveRecord;
use yii\vyiiw\package\translate\models\TranslateText;

/**
 * Переводы полей модели в таблицу `translatetext`.
 *
 * ---------------------------------------------------------------------------
 * Что изменилось относительно исходной версии
 * ---------------------------------------------------------------------------
 * 1. Набор переводимых полей настраивается через [[fields]]. Раньше шесть
 *    имён (`title`, `h1`, `keywords`, `short`, `text`, `description`) были
 *    зашиты в трёх местах: в `beforeTranslate()`, в `afterTranslate()` и в
 *    виджете. Модель с колонкой `name` (город, улица, страна) перевести
 *    было нельзя — виджет рисовал вкладки, а сохранять было нечего.
 *
 * 2. Запись идёт через [[writeTranslation()]] с проверкой `hasAttribute()`:
 *    исходный код обращался к `$this->owner->title` напрямую, и на модели
 *    без такой колонки это `UnknownPropertyException` посреди сохранения.
 *
 * 3. POST читается из `translations[...]` в корне запроса. Исходно ключ
 *    искался внутри массива формы (`ModelName[translations]`), из-за чего
 *    виджет, отрисованный полем `$form->field(...)`, не сохранялся вообще.
 *
 * ---------------------------------------------------------------------------
 * Использование
 * ---------------------------------------------------------------------------
 * ```php
 * public function behaviors()
 * {
 *     return [
 *         [
 *             'class' => \yii\vyiiw\package\translate\behaviors\TranslateBehavior::class,
 *             'fields' => ['name'],          // по умолчанию — набор пакета
 *         ],
 *     ];
 * }
 * ```
 *
 * Модель обязана наследовать [[\yii\vyiiw\components\ActiveRecord]]: набор
 * ошибок форматируется его методом, а `getDb()` умеет перехватить «Unknown
 * database» при установке.
 */
class TranslateBehavior extends \yii\base\Behavior
{
    /**
     * Переводимые поля.
     *
     * Значение по умолчанию — исторический набор пакета, чтобы поведение
     * можно было поставить на старую модель, ничего не указывая.
     *
     * @var string[]
     */
    public $fields = ['title', 'h1', 'keywords', 'short', 'text', 'description'];

    /** @var array<string, array<string, mixed>> кэш загруженных переводов */
    private $_translations = [];

    /**
     * {@inheritdoc}
     */
    public function events()
    {
        return [
            ActiveRecord::EVENT_BEFORE_INSERT => 'beforeTranslate',
            ActiveRecord::EVENT_BEFORE_UPDATE => 'beforeTranslate',
            ActiveRecord::EVENT_AFTER_INSERT => 'afterTranslate',
            ActiveRecord::EVENT_AFTER_UPDATE => 'afterTranslate',
            ActiveRecord::EVENT_AFTER_DELETE => 'afterDelete',
        ];
    }

    /**
     * Данные переводов из POST: `['en' => ['title' => '…'], …]`.
     *
     * Ищется в двух местах: в корне запроса (виджет в `$form->field()`)
     * и внутри массива формы (старые шаблоны). Пусто — поведение молчит.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function postedTranslations()
    {
        $post = Yii::$app->request->post('translations');

        if (is_array($post)) {
            return $post;
        }

        $formName = $this->owner->formName();
        $data = Yii::$app->request->post($formName);

        if (is_array($data) && isset($data['translations']) && is_array($data['translations'])) {
            return $data['translations'];
        }

        return [];
    }

    /**
     * Вписать перевод текущего языка в основные колонки модели.
     *
     * Так форма редактируется в одном месте: базовые поля берут значение
     * активного языка, а не только основного. Если перевод для текущего
     * языка пуст, колонка остаётся нетронутой — затирать основное значение
     * пустой вкладкой нельзя.
     */
    public function beforeTranslate()
    {
        $posted = $this->postedTranslations();

        if ($posted === []) {
            return;
        }

        $language = $this->currentLanguage();

        if (!isset($posted[$language]) || !is_array($posted[$language])) {
            return;
        }

        foreach ($posted[$language] as $field => $value) {
            if (!$this->owner->hasAttribute($field) || !is_string($value) || trim($value) === '') {
                continue;
            }

            $this->owner->{$field} = $value;
        }
    }

    /**
     * Сохранить присланные переводы в `translatetext`.
     */
    public function afterTranslate()
    {
        $posted = $this->postedTranslations();

        if ($posted === []) {
            return;
        }

        foreach ($posted as $language => $fields) {
            if (!is_array($fields) || trim((string) $language) === '') {
                continue;
            }

            $translate = $this->findTranslation((string) $language);

            if ($translate === null) {
                $translate = new TranslateText();
                $translate->class = get_class($this->owner);
                $translate->item_id = $this->owner->getPrimaryKey();
                $translate->lang = (string) $language;
            }

            foreach ($fields as $field => $value) {
                if (!in_array($field, $this->fields, true)) {
                    continue;
                }

                $translate->{$field} = is_string($value) ? trim($value) : $value;
            }

            // пустая вкладка — перевода нет: удаляем строку, а не храним
            // шесть пустых колонок
            if ($translate->isEmpty()) {
                if (!$translate->isNewRecord) {
                    $translate->delete();
                }

                continue;
            }

            $translate->save(false);
        }
    }

    /**
     * Удалить переводы вместе с записью.
     */
    public function afterDelete()
    {
        TranslateText::deleteAll([
            'class' => get_class($this->owner),
            'item_id' => $this->owner->getPrimaryKey(),
        ]);
    }

    /**
     * Перевод текущего языка или сама модель, если перевода нет.
     *
     * @return ActiveRecord|TranslateText
     */
    public function getTranslate()
    {
        $translate = $this->findTranslation($this->currentLanguage());

        return $translate !== null ? $translate : $this->owner;
    }

    /**
     * Перевод для языка (создаётся пустым, если его нет) — удобно в формах.
     *
     * @return TranslateText
     */
    public function getTranslateText()
    {
        $translate = $this->findTranslation($this->currentLanguage());

        if ($translate === null) {
            $translate = new TranslateText([
                'class' => get_class($this->owner),
                'item_id' => $this->owner->getPrimaryKey(),
                'lang' => $this->currentLanguage(),
            ]);
        }

        return $translate;
    }

    /**
     * Все переводы модели: `['en' => TranslateText, …]`.
     *
     * @return array<string, TranslateText>|false
     */
    public function getTranslations()
    {
        $key = get_class($this->owner) . '#' . $this->owner->getPrimaryKey();

        if (isset($this->_translations[$key])) {
            return $this->_translations[$key];
        }

        if ($this->owner->getPrimaryKey() === null) {
            return false;
        }

        $rows = TranslateText::find()
            ->where([
                'class' => get_class($this->owner),
                'item_id' => $this->owner->getPrimaryKey(),
            ])
            ->all();

        if ($rows === []) {
            return false;
        }

        $result = [];

        foreach ($rows as $row) {
            $result[(string) $row->lang] = $row;
        }

        return $this->_translations[$key] = $result;
    }

    /**
     * {@inheritdoc}
     *
     * Виджет пишет `$model->translations = [...]`, а исходный код просто
     * складывал массив в свойство — здесь это явный сеттер, чтобы значение
     * не терялось при чтении через getter.
     */
    public function setTranslations($values)
    {
        $key = get_class($this->owner) . '#' . $this->owner->getPrimaryKey();
        $this->_translations[$key] = $values;
    }

    /**
     * Перевод для указанного языка.
     *
     * @param string $language
     *
     * @return TranslateText|null
     */
    protected function findTranslation($language)
    {
        if ($this->owner->getPrimaryKey() === null) {
            return null;
        }

        return TranslateText::find()
            ->where([
                'class' => get_class($this->owner),
                'item_id' => $this->owner->getPrimaryKey(),
                'lang' => $language,
            ])
            ->one();
    }

    /**
     * Язык интерфейса в двухбуквенном виде: `ru-RU` → `ru`.
     *
     * @return string
     */
    protected function currentLanguage()
    {
        $language = strtolower((string) Yii::$app->language);
        $parts = preg_split('/[-_]/', $language);

        return $parts[0] !== '' ? $parts[0] : $language;
    }
}
