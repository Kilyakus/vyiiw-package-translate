<?php

use yii\bootstrap5\Tabs;
use yii\helpers\Html;
use yii\vyiiw\widgets\Redactor;

/**
 * Держатель значения для Redactor.
 *
 * `yii\vyiiw\widgets\Redactor` устроен как `InputWidget`: ему нужны
 * `model` и `attribute`, из них он строит id поля, а `run()` сам рисует
 * `<textarea>` через `Html::activeTextarea($model, $attribute)` — свои
 * `options` виджет не применяет.
 *
 * Имя переводимого поля — `translations[en][text]`. Квадратные скобки
 * атрибутом быть не могут (`Html::getInputId()` бросает исключение), но
 * они законны как имя формы. Поэтому держатель возвращает `formName()`
 * вида `translations[en]`, а атрибутом служит само имя поля:
 *
 * ```
 * name = translations[en] . [text]  → translations[en][text]
 * id   = translations-en-text
 * ```
 *
 * Значение отдаётся магическим `__get`: колонки у держателя нет, есть
 * карта «поле => значение».
 */
class RedactorHolder extends \yii\base\Model
{
    /** @var string язык перевода: подставляется в имя формы */
    public $code = '';

    /** @var array<string, string> значения полей */
    public $values = [];

    /**
     * {@inheritdoc}
     */
    public function formName()
    {
        return 'translations[' . $this->code . ']';
    }

    /**
     * Значение поля — редактор предзаполняет textarea им.
     *
     * @param string $name
     *
     * @return string
     */
    public function __get($name)
    {
        if (array_key_exists($name, $this->values)) {
            return $this->values[$name];
        }

        return parent::__get($name);
    }

    /**
     * {@inheritdoc}
     */
    public function __isset($name)
    {
        return array_key_exists($name, $this->values) || parent::__isset($name);
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [];
    }
}

/**
 * Вкладки языков для перевода полей модели.
 *
 * @var \yii\db\ActiveRecord $model
 * @var array                $translations переводы `[lang => [field => value]]`
 * @var array                $languages    языки `[код => подпись]`
 * @var string[]             $fields       переводимые поля
 * @var array                $redactorOptions
 * @var string|null          $attribute    не используется, оставлен для совместимости
 */

/*
 * Языки приходят картой «код => подпись», уже приведённой к одному виду
 * в TranslateForm::languages(). Дублировать здесь выбор источника нельзя:
 * раньше вид и виджет решали это независимо, и карта `['en' => 'English']`
 * давала вкладку с подписью «en» и полями по ключу 0.
 */
$available = $languages;

// поля, которые реально есть у модели: вид виджета можно переиспользовать
// с набором, где часть колонок не объявлена
$fields = isset($fields) && $fields !== [] ? $fields : [];

$tabs = [];

foreach ($available as $code => $label) {
    $content = '';

    foreach ($fields as $field) {
        if (!method_exists($model, 'hasAttribute') || !$model->hasAttribute($field)) {
            continue;
        }

        // перевод, если он уже есть, иначе — значение самого поля:
        // редактор открывает форму на текущих данных, а не на пустоте
        $value = $translations[$code][$field] ?? $model->{$field};

        $inputName = 'translations[' . $code . '][' . $field . ']';

        /*
         * Тип поля — по колонке, а не по имени: `name`, `title`, `h1` —
         * однострочные, `keywords` — теги, остальное (text, description) —
         * редактор. Раньше всё, что не title/h1/keywords, уходило в
         * Redactor, и короткое название города получало полноценный WYSIWYG.
         */
        // id строится вручную: Html::getInputId() бросает
        // InvalidArgumentException на имени с квадратными скобками
        $inputId = 'translate-' . $code . '-' . $field;

        if (in_array($field, ['name', 'title', 'h1'], true)) {
            $input = Html::textInput($inputName, $value, [
                'class' => 'form-control',
                'id' => $inputId,
            ]);
        } elseif ($field === 'keywords') {
            /*
             * Теги — обычное текстовое поле через запятую.
             *
             * `yii\vyiiw\widgets\TagsInput` наследует
             * `dosamigos\selectize\SelectizeTextInput`, а тот на всех
             * версиях требует `yiisoft/yii2-bootstrap` (BS3). Проект на
             * Bootstrap 5: подключение тегового виджета тянуло второй
             * бутстрап и падало на «Class yii\bootstrap\BootstrapAsset
             * does not exist». Формат хранения тот же — строка с
             * разделителями, парсинг на стороне приложения.
             */
            $input = Html::textInput($inputName, $value, [
                'class' => 'form-control',
                'id' => $inputId,
                'placeholder' => 'через запятую',
            ]);
        } else {
            /*
             * Поле-редактор собирается из двух частей, и это не обходной
             * путь, а единственный рабочий: `yii\vyiiw\widgets\Redactor`
             * рисует `<textarea>` сам через `activeTextarea($model,
             * $attribute)` — без своих `options`, с id и name, жёстко
             * выведенными из модели. Имя `translations[en][text]`
             * атрибутом быть не может: `Html::getInputId()` бросает
             * исключение на квадратных скобках.
             *
             * Поэтому textarea рисует вид (правильные id/name и значение),
             * а виджет `Redactor` только подключает ассеты и инициализирует
             * редактор на этом же id. Держатель даёт виджету валидный
             * атрибут, id которого совпадает с id textarea.
             */
            $holder = new RedactorHolder();
            $holder->code = $code;
            $holder->values = [$field => (string) $value];

            /*
             * Разметку рисует сам виджет: `run()` выводит
             * `Html::activeTextarea($model, $attribute)`, а `registerScript()`
             * вешает редактор на `Html::getInputId($model, $attribute)`.
             * Держатель даёт и правильное имя, и совпадающий id, поэтому
             * редактор и поле — один и тот же элемент.
             */
            $input = Redactor::widget([
                'model' => $holder,
                'attribute' => $field,
                'options' => $redactorOptions,
            ]);
        }

        // подпись — из attributeLabels модели, иначе имя поля
        $labels = $model->attributeLabels();
        $labelText = $labels[$field] ?? $model->getAttributeLabel($field);

        $content .= Html::tag('div', Html::label($labelText, $inputId) . $input, ['class' => 'mb-3']);
    }

    $tabs[] = [
        // вместо пакета флагов (kilyakus/yii2-widget-flag) — код языка
        // в бейдже: зависимость на SVG-флаги ради заголовка вкладки не
        // нужна, а код не зависит от наличия иконки для редкой локали
        'label' => Html::tag('span', strtoupper((string) $code), [
            'class' => 'badge rounded-pill text-bg-light border me-1',
            'title' => (string) $label,
        ]) . Html::encode($label !== $code ? $label : ''),
        'content' => $content,
        'active' => $code == Yii::$app->language,
    ];
}

echo Html::tag('div', Tabs::widget(['encodeLabels' => false, 'items' => $tabs]), ['class' => 'language-tabs']);

$this->registerCss(<<< 'CSS'
.language-tabs {width:100%;position:relative;}
.language-tabs > .nav-tabs {margin:0;border-bottom:1px solid #ebedf2;}
.language-tabs > .nav-tabs > li > a:hover {background-color:#ebedf2;border-color:transparent transparent #ebedf2;}
.language-tabs > .nav-tabs > li.active > a,
.language-tabs > .nav-tabs > li.active > a:hover,
.language-tabs > .nav-tabs > li.active > a:focus {background:#FFF;border-color:#ebedf2;border-bottom-color:transparent;}
.language-tabs > .tab-content {margin-bottom:2rem;padding:1rem;background:#FFF;border:1px solid #ebedf2;border-top:0;border-radius:0 0 4px 4px;box-shadow:0px 0px 13px 0px rgba(82, 63, 105, 0.05);}
.language-tabs > .tab-content .form-group,
.language-tabs > .tab-content .form-group .note-editor {margin-bottom:0;}
CSS, [], 'behavior-translate');
