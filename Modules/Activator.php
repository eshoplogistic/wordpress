<?php

namespace eshoplogistic\WCEshopLogistic\Modules;

use eshoplogistic\WCEshopLogistic\Contracts\ModuleInterface;
use eshoplogistic\WCEshopLogistic\DB\Migrator;
use eshoplogistic\WCEshopLogistic\DB\Migrations\CreateShippingMethodsTable;

if ( ! defined('ABSPATH') ) {
    exit;
}

class Activator implements ModuleInterface
{
	public function init()
    {
        register_activation_hook(WC_ESL_PLUGIN_ENTRY, [$this, 'activate']);
        register_deactivation_hook(WC_ESL_PLUGIN_ENTRY, [$this, 'deactivate']);
    }

    public function activate()
    {
        $migrator = new Migrator();

        $migrator->addMigration( new CreateShippingMethodsTable() );

        $migrator->run();

        wp_clear_scheduled_hook(WC_ESL_PREFIX . 'update_settings');

        wp_schedule_event(
            time(),
            'daily',
            WC_ESL_PREFIX . 'update_settings'
        );
    }

    public function deactivate()
    {
        wp_clear_scheduled_hook(WC_ESL_PREFIX . 'update_settings');
        // Опрос статусов выгруженных заказов (Cron\UnloadingCron): без этого событие оставалось
        // в wp-cron после деактивации и срабатывало впустую. При повторной активации
        // UnloadingCron::init() снова ставит его, если опрос включён в настройках.
        wp_clear_scheduled_hook('esl_update_status_cron');
        // Обход автовыгрузки (Action Scheduler): без плагина задача падала бы. Задачи заказов не трогаем —
        // их состояние в мете заказа, после активации обход восстановит недостающие задачи.
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('wc_esl_autoexport_sweep', array(), 'wc-esl-autoexport');
        }
        delete_transient('wc_esl_autoexport_schedule_checked');
    }
}
