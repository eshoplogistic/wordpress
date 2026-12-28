<?php

namespace eshoplogistic\WCEshopLogistic\Helpers;

use eshoplogistic\WCEshopLogistic\DB\OptionsRepository;

if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Единая точка входа для отладочных логов плагина в WooCommerce > Статус > Журналы
 * (источник "wc-esl-shipping"). Переменные данные (массивы, флаги и т.п.) нужно передавать
 * вторым аргументом $context, а не встраивать в текст сообщения через var_export/json_encode —
 * тогда лог-вьюер WooCommerce сворачивает их в блок "Дополнительный контекст" вместо
 * нечитаемой простыни прямо в строке лога (тот же механизм, что и у логов "place-order-debug").
 *
 * Также централизует проверку настройки "wc_esl_shipping_plugin_enable_log", чтобы её не
 * дублировать в каждом месте, где нужно что-то залогировать.
 */
class EslLogger
{
	/**
	 * @var bool|null
	 */
	private static $enabled = null;

	public static function debug($message, array $context = array())
	{
		self::write('debug', $message, $context);
	}

	public static function info($message, array $context = array())
	{
		self::write('info', $message, $context);
	}

	private static function write($level, $message, array $context)
	{
		if ( ! self::isEnabled() || ! function_exists('wc_get_logger') )
			return;

		if ( ! isset($context['source']) )
			$context['source'] = 'wc-esl-shipping';

		$secrets = self::secrets();
		wc_get_logger()->log($level, self::maskSecrets($message, $secrets), self::maskSecrets($context, $secrets));
	}

	/**
	 * Скрывает в записи ключ API и партнёрский ключ (как Logger::maskSecrets в модуле Битрикса 4.1.37).
	 * Из запроса ключ в журнал не попадает (EshopLogisticApi::sendRequest добавляет его к копии
	 * данных), но API в ответе на расчёт возвращает копию запроса (debug.request) вместе с ключами,
	 * а журнал WooCommerce читают не только владельцы ключа. Маскируем по значению, а не по имени
	 * поля: "key" в данных виджета - код службы, он нужен для диагностики. Остаются последние
	 * 4 символа, чтобы было видно, каким ключом шёл запрос.
	 *
	 * @param mixed $value   строка или массив (обходится рекурсивно; ключи массива не меняются)
	 * @param array $secrets значения для маскировки; по умолчанию - self::secrets()
	 * @return mixed
	 */
	public static function maskSecrets($value, ?array $secrets = null)
	{
		if ( null === $secrets )
			$secrets = self::secrets();
		if ( ! $secrets )
			return $value;

		if ( is_array($value) ) {
			foreach ( $value as $k => $item )
				$value[$k] = self::maskSecrets($item, $secrets);
			return $value;
		}
		if ( ! is_string($value) )
			return $value;

		foreach ( $secrets as $secret )
			$value = str_replace($secret, '***' . substr($secret, -4), $value);

		return $value;
	}

	/** @return string[] ключи длиной от 8 символов (короткие не маскируем - замена задела бы обычный текст) */
	private static function secrets()
	{
		$secrets = array(
			trim((string) ( new OptionsRepository() )->getOption('wc_esl_shipping_api_key')),
			\eshoplogistic\WCEshopLogistic\Api\EshopLogisticApi::PARTNER_KEY,
		);

		return array_values(array_filter($secrets, function ($secret) {
			return strlen($secret) >= 8;
		}));
	}

	private static function isEnabled()
	{
		if ( null === self::$enabled ) {
			self::$enabled = '1' === ( new OptionsRepository() )->getOption('wc_esl_shipping_plugin_enable_log');
		}

		return self::$enabled;
	}
}
