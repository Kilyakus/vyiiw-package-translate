<?php

/*
 * This file is part of the kilyakus/vyiiw-package-translate project.
 *
 * (c) Kilyakus <https://github.com/Kilyakus>
 *
 * For the full copyright and license information, please view
 * the LICENSE.md file that was distributed with this source code.
 */

namespace yii\vyiiw\package\translate\migrations;

use yii\db\Migration;

/**
 * Таблица переводов `translatetext`.
 *
 * До этой миграции таблицы не было ни в одном пакете набора: `TranslateText`
 * на неё ссылался, а создать её было нечем. Установка «composer require +
 * migrate» давала «Table 'translatetext' doesn't exist» на первом же
 * сохранении переводимой записи.
 *
 * ---------------------------------------------------------------------------
 * Структура
 * ---------------------------------------------------------------------------
 * Одна строка = перевод одной записи на один язык. Привязка — пара
 * `class` + `item_id`: таблица общая для всех переводимых моделей, в отличие
 * от схемы «своя таблица переводов на каждую модель».
 *
 * `class` хранит FQCN (`yii\vyiiw\models\Page`), а не короткое имя: модули
 * проекта содержат одноимённые модели (`Page`, `Category`), и по короткому
 * имени переводы двух разных страниц оказались бы в одной куче.
 *
 * ---------------------------------------------------------------------------
 * Применение
 * ---------------------------------------------------------------------------
 * ```php
 * 'controllerMap' => [
 *     'migrate' => [
 *         'class' => \yii\console\controllers\MigrateController::class,
 *         'migrationNamespaces' => [
 *             'yii\vyiiw\package\translate\migrations',
 *         ],
 *     ],
 * ],
 * ```
 *
 * или разово:
 * `php yii migrate --migrationPath=@vendor/kilyakus/vyiiw-package-translate/src/migrations`
 */
class m000000_000010_create_translatetext_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('{{%translatetext}}', [
            'id' => $this->primaryKey(),

            // модель, к которой относится перевод
            'class' => $this->string(255)->notNull(),
            'item_id' => $this->integer()->notNull(),

            // язык перевода: ru, en, de … (string(8) — влезает «en-US»)
            'lang' => $this->string(8)->notNull(),

            // название: справочники (город, улица, страна)
            'name' => $this->string(255),

            // текстовые поля пакета
            'title' => $this->string(255),
            'h1' => $this->string(255),
            'keywords' => $this->string(255),
            'short' => $this->text(),
            'text' => $this->text(),
            'description' => $this->text(),

            'created_at' => $this->integer(),
            'updated_at' => $this->integer(),
        ], $this->tableOptions());

        // выборка переводов записи — самый частый запрос
        $this->createIndex(
            'translatetext_item_idx',
            '{{%translatetext}}',
            ['class', 'item_id']
        );

        // один язык у одной записи встречается один раз: без этого
        // повторное сохранение плодило дубли, и `getTranslate()` возвращал
        // первый попавшийся
        $this->createIndex(
            'translatetext_unique_idx',
            '{{%translatetext}}',
            ['class', 'item_id', 'lang'],
            true
        );

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%translatetext}}');

        return true;
    }

    /**
     * Опции таблицы под драйвер: InnoDB и utf8mb4 там, где это применимо.
     *
     * У MySQL до 5.7.7 индекс по utf8mb4-строке занимал больше места, чем
     * позволял лимит в 767 байт; здесь ключ по `class(255) + item_id + lang`
     * укладывается в 1024 байта при utf8mb4 и COMPACT — это заведомо
     * укладывается в современные лимиты, но старые серверы лучше проверить.
     *
     * @return string|null
     */
    protected function tableOptions()
    {
        if ($this->db->driverName !== 'mysql') {
            return null;
        }

        return 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB';
    }
}
