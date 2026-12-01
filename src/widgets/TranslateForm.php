<?php
namespace yii\vyiiw\package\translate\widgets;

use Yii;
use yii\base\Widget;
use yii\base\InvalidConfigException;
use yii\helpers\Url;
use yii\helpers\Html;
use yii\helpers\ArrayHelper;
use yii\vyiiw\package\translate\models\TranslateText;
use yii\vyiiw\widgets\Redactor;

class TranslateForm extends Widget
{
    public $form;

    public $model;

    public $attribute;

    public $redactorOptions = [
        // 'usePresets' => false,
        'pluginOptions' => [
            'tabsize' => 2,
            'minHeight' => 150,
            'maxHeight' => 400,
            'focus' => false,
            // 'toolbar' => [
            //     ['style1', ['style', 'clear', 'hr']],
            //     ['insert', ['link', 'picture', 'video', 'table']],
            // ],
        ],
    ];

    public $uploadUrl;

    /**
     * Поля, которые переводятся.
     *
     * По умолчанию — исторический набор пакета. Если задать явно, работает
     * с любыми колонками модели: `['name']` для справочников, `['title']`
     * для страниц. Раньше набор был зашит в поведение и виджет, и поле
     * `name` (название города, улицы) перевести было нельзя — виджет
     * рисовал вкладки, а сохранять было нечего.
     *
     * @var string[]
     */
    public $fields = ['title', 'h1', 'keywords', 'short', 'text', 'description'];

    /**
     * Настройки редактора по умолчанию.
     *
     * `yii\vyiiw\widgets\Redactor` — это Redactor поверх
     * `yii\widgets\InputWidget`: все его настройки живут в одном массиве
     * [[$redactorOptions]], а не в отдельных свойствах. Прежний пресет
     * задавал `theme`, `codemirror`, `emoji` — у виджета таких свойств
     * нет, и подключение формы падало на «Setting unknown property».
     *
     * Ключи — настройки самого Redactor (они уходят в JS-инициализацию).
     *
     * @var array
     */
    protected $redactorPresets = [
        'minHeight' => 150,
        'maxHeight' => 400,
        'tabsize' => 2,
        'focus' => true,
    ];

    /**
     * {@inheritdoc}
     */
    public function init()
    {
        parent::init();

        if (empty($this->model)) {
            throw new InvalidConfigException('Required `model` param isn\'t set.');
        }

        // `attribute` больше не обязателен: виджет рисует все поля из
        // [[fields]]. Параметр остался для вызовов, где он передаётся,
        // но на разметку не влияет.

        // настройки редактора: по умолчанию дополняются пользовательскими
        $this->redactorOptions = ArrayHelper::merge($this->redactorPresets, $this->redactorOptions);

        // адрес загрузки картинок и файлов из редактора
        if (empty($this->redactorOptions['imageUpload'])) {
            $this->redactorOptions['imageUpload'] = $this->uploadUrl
                ?: Url::to(['/redactor/upload/images', 'dir' => '/redactor/' . Yii::$app->user->id . '/images']);
        }

        if (empty($this->redactorOptions['fileUpload'])) {
            $this->redactorOptions['fileUpload'] = $this->uploadUrl
                ?: Url::to(['/redactor/upload/files', 'dir' => '/redactor/' . Yii::$app->user->id . '/files']);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function run()
    {
        $model = $this->model;

        $translations = TranslateText::find()
            ->where(['class' => $model::className(), 'item_id' => $model->primaryKey])
            ->asArray()
            ->all();
        $translations = ArrayHelper::index($translations, 'lang');

        /*
         * Пустая форма показывает в каждом языке текущие значения полей:
         * редактор видит, что переводить, а не пустые поля.
         *
         * Значения берутся из `$model`, а не присваиваются в
         * `$model->translations`: это свойство существует только когда к
         * модели подключено TranslateBehavior, и без поведения присваивание
         * бросало UnknownPropertyException — виджет падал целиком.
         */
        if (empty($translations)) {
            foreach ($this->languages() as $code => $label) {
                $fields = [];

                foreach ($this->fields as $field) {
                    // только объявленные в модели поля: обращение к
                    // отсутствующему атрибуту — исключение, а не null
                    if ($model->hasAttribute($field)) {
                        $fields[$field] = $model->{$field};
                    }
                }

                $translations[$code] = $fields;
            }
        }

        return $this->render('translation_form', [
            'model' => $model,
            'translations' => $translations,
            'attribute' => $this->attribute,
            'fields' => $this->fields,
            'languages' => $this->languages(),
            'redactorOptions' => $this->redactorOptions,
        ]);
    }

    /**
     * Языки для вкладок.
     *
     * Порядок источников: `urlManager->languages` (его добавляет
     * kilyakus/yii2-component-urlmanager), `params['languages']`, язык
     * приложения. Обычный yii\web\UrlManager свойства `languages` не
     * имеет, поэтому второй и третий варианты — не «на всякий случай»,
     * а рабочий путь для приложений без этого компонента.
     *
     * @return array<string, string> код языка => подпись
     */
    protected function languages()
    {
        $languages = [];

        if (property_exists(Yii::$app->urlManager, 'languages') && !empty(Yii::$app->urlManager->languages)) {
            $languages = Yii::$app->urlManager->languages;
        } elseif (!empty(Yii::$app->params['languages'])) {
            $languages = Yii::$app->params['languages'];
        } else {
            $languages = [Yii::$app->language];
        }

        $result = [];

        foreach ($languages as $key => $language) {
            // карта может быть списком ['en','ru'] или ['en' => 'English']
            if (is_string($key)) {
                $result[$key] = (string) $language;
            } else {
                $result[(string) $language] = (string) $language;
            }
        }

        return $result;
    }
}