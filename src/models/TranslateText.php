<?php
namespace yii\vyiiw\package\translate\models;

use Yii;
use yii\helpers\HtmlPurifier;
use yii\vyiiw\validators\EscapeValidator;

/**
 * Перевод одной записи на один язык.
 *
 * Строка привязана к модели парой `class` + `item_id`: таблица общая для
 * всех переводимых моделей проекта. `class` хранит FQCN (`yii\vyiiw\models\Page`),
 * поэтому переименование класса модели осиротит её переводы — при
 * переименовании нужен UPDATE по колонке `class`.
 *
 * @property string $lang
 * @property string|null $name
 * @property string|null $title
 * @property string|null $h1
 * @property string|null $keywords
 * @property string|null $short
 * @property string|null $text
 * @property string|null $description
 */
class TranslateText extends \yii\vyiiw\components\ActiveRecord
{
	/**
	 * {@inheritdoc}
	 */
	public function behaviors()
	{
		return [
			// `created_at`/`updated_at` объявлены в миграции, но раньше
			// никто их не заполнял: строки переводов сохранялись с NULL и
			// сортировка «свежие сверху» не работала
			'ts' => \yii\behaviors\TimestampBehavior::class,
		];
	}

	public static function tableName()
	{
		return 'translatetext';
	}

	/**
	 * Пустой перевод: все поля, которые переводит поведение, не заполнены.
	 *
	 * Пустая строка в таблице не нужна: она занимает место и мешает
	 * виджету, который считает наличие строки за наличие перевода.
	 *
	 * @return bool
	 */
	public function isEmpty()
	{
		foreach (['name', 'title', 'h1', 'keywords', 'short', 'text', 'description'] as $field) {
			if (trim((string) $this->{$field}) !== '') {
				return false;
			}
		}

		return true;
	}

	public function rules()
	{
		return [
			[['lang'], 'required'],
			[['lang', 'title', 'h1', 'keywords', 'short', 'text', 'description'], 'trim'],
			[['lang', 'title', 'h1', 'keywords'], 'string', 'max' => 255],
			// название справочника (город, улица) короче, но проходит те же правила
			[['name'], 'trim'],
			[['name'], 'string', 'max' => 255],
			[['short', 'text', 'description'], 'safe'],
			['description', 'filter', 'filter' => function ($value) {
				/*
				 * Очистка HTML — только если пакет установлен.
				 * `ezyang/htmlpurifier` не значился в require, и на чистой
				 * установке класс не находился: сохранение падало на
				 * «Class not found» вместо внятной ошибки.
				 */
				if (!class_exists(HtmlPurifier::class)) {
					return $value;
				}

				$value = HtmlPurifier::process($value, [
					'HTML.Allowed' => 'div[class],p[class],br,b,strong,i,u,s,em,a[href|target],ul,li,ol,hr,span[style|class],font[color|size|style|class],h1,h2,h3,h4,h5,h6,sub,sup,blockquote[class],pre[class],img[alt|src|style],iframe[class|frameborder|src|width|height|scrolling],table[class],tr,th,td',
					'CSS.MaxImgLength' => null,
					'CSS.AllowedProperties' => 'color,background-color,border,width,height,font-family,font-size,font-weight,line-height',
					'HTML.SafeIframe' => true,
					'URI.SafeIframeRegexp' => '%^(https?:)?//(www\.youtube(?:-nocookie)?\.com/embed/|player\.vimeo\.com/video/|www\.facebook\.com/)%',
					'Attr.AllowedFrameTargets' => ['_blank']
				]);
				return $this->strip_tags($value);
			}],
			[['lang', 'title'], EscapeValidator::class],
		];
	}

	protected function strip_tags($value)
	{
		$tags = ['div','p','span','font','b','strong','i'];
		foreach ($tags as $tag)
		{
			$value = str_replace('<' . $tag . '><br /></' . $tag . '>', '', $value);
		}
		foreach ($tags as $tag)
		{
			$value = str_replace('<' . $tag . '></' . $tag . '>', '', $value);
		}
		$value = preg_replace('~(<(.*)[^<>]*>\s*<\/\\2>)~i', '', $value);
		$value = htmlentities($value);
		$value = str_replace('&nbsp;', '', $value);
		$value = str_replace('background-color:transparent;', '', $value);

		$value = htmlspecialchars_decode($value);

		return $value;
	}

	public function attributeLabels()
	{
		return [
			'lang'			=> Yii::t('translate', 'Language'),
			'name'			=> Yii::t('translate', 'Name'),
			'title'			=> Yii::t('translate', 'Title'),
			'h1'			=> Yii::t('translate', 'H1 header'),
			'keywords'		=> Yii::t('translate', 'Keywords'),
			'short'			=> Yii::t('translate', 'Short'),
			'text'			=> Yii::t('translate', 'Text'),
			'description'	=> Yii::t('translate', 'Description'),
		];
	}
}
