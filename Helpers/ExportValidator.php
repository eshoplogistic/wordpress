<?php

namespace eshoplogistic\WCEshopLogistic\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Проверка полей выгрузки заказа в ТК на сервере — порт eslUnlCheckField()/eslUnloadingValidate()
 * из assets/js/settings_unloading.js (и Helpers\ExportValidator модуля Битрикс 4.1.34-4.1.36),
 * правьте оба места.
 *
 * Нужна автовыгрузке: формы и менеджера там нет, а запрос с пустым адресом или неверным телефоном
 * ТК всё равно отклонит. Правила консервативные, как у формы: обязательны только поля, без которых
 * сервер собирает неполный запрос, формат проверяется только у заполненного поля и только там, где
 * он однозначен. Выключенные, скрытые правилами видимости, служебные и readonly поля не проверяются.
 * Кроме правил плагина — то, что в браузере проверяет сама форма (атрибуты required и pattern):
 * с такими ошибками менеджер тоже не смог бы нажать «Выгрузить».
 */
class ExportValidator {

	/** Обязательны всегда, когда поле есть на форме и активно (ESL_UNL_REQUIRED) */
	const REQUIRED = array(
		'terminal-code',
		'receiver-region',
		'receiver-city',
		'receiver-street',
		'receiver-house',
		'receiver-name',
		'receiver-phone',
		'sender-name',
		'sender-phone',
		'sender-email',
		'sender-terminal',
		'delivery[location_to][address][index]',
	);

	/** Обязательны только при заборе груза ТК, pick_up == 1 (ESL_UNL_REQUIRED_ON_PICKUP) */
	const REQUIRED_ON_PICKUP = array( 'sender-region', 'sender-city', 'sender-street', 'sender-house' );

	/** Типы документа «паспорт гражданина РФ» (ESL_UNL_RF_PASSPORT_TYPES) */
	const RF_PASSPORT_TYPES = array( 'passport', '10' );

	/**
	 * Ошибки полей в порядке формы.
	 *
	 * @param array $fields ExportDataBuilder::getFormFields()
	 * @return array список ['name', 'code', 'message', 'card', 'label']
	 */
	public static function validate( array $fields ) {
		$byName = array();
		foreach ( $fields as $field ) {
			if ( ! isset( $byName[ $field['name'] ] ) ) {
				$byName[ $field['name'] ] = $field;
			}
		}

		$errors = array();
		foreach ( $fields as $field ) {
			if ( $field['name'] === '' || ! self::isActive( $field ) ) {
				continue;
			}
			$error = self::checkField( $field, $byName );
			if ( $error === null ) {
				$error = self::checkNative( $field );
			}
			// Наименование места пустым быть не может — без него ТК не примет место
			if ( $error === null && preg_match( '/^products\[\d+\]\[name\]$/', $field['name'] ) && self::jsTrim( $field['value'] ) === '' ) {
				$error = array( 'REQUIRED' );
			}
			if ( $error !== null ) {
				$errors[] = self::error( $field, $error[0], $error[1] ?? array() );
			}
		}

		return $errors;
	}

	/**
	 * Дополнительные проверки только для автовыгрузки (в форме менеджер увидит ответ ТК и исправит
	 * сам, а без них автовыгрузке остаётся отправлять заведомо отклоняемый запрос):
	 * - ПЭК: фамилия получателя-физлица («Не указано имя или фамилия получателя»);
	 * - Деловые Линии: у отправителя-контрагента наименование или ИНН («Требуется указать отправителя»).
	 *
	 * @param array  $fields  ExportDataBuilder::getFormFields()
	 * @param string $carrier код ТК
	 * @return array как validate()
	 */
	public static function validateAuto( array $fields, $carrier ) {
		$active = array();
		foreach ( $fields as $field ) {
			if ( $field['name'] !== '' && ! isset( $active[ $field['name'] ] ) && self::isActive( $field ) ) {
				$active[ $field['name'] ] = $field;
			}
		}
		$empty = function ( $name ) use ( $active ) {
			return ! isset( $active[ $name ] ) || self::jsTrim( $active[ $name ]['value'] ) === '';
		};

		$errors = array();
		if ( $carrier === 'pecom' && isset( $active['receiver[last_name]'] ) && $empty( 'receiver[last_name]' ) ) {
			$errors[] = self::error( $active['receiver[last_name]'], 'REQUIRED' );
		}
		if ( $carrier === 'delline' && $empty( 'sender[counteragent][name]' ) && $empty( 'sender[counteragent][inn]' ) ) {
			$errors[] = self::error( $active['sender[counteragent][name]'] ?? array( 'name' => 'sender[counteragent][name]' ), 'COUNTERAGENT' );
		}

		return $errors;
	}

	/**
	 * Ошибки одной строкой — для журнала и примечания в заказе.
	 *
	 * @param array $errors validate()
	 * @return string
	 */
	public static function formatErrors( array $errors ) {
		$lines = array();
		foreach ( $errors as $error ) {
			$label = $error['label'] !== '' ? $error['label'] : $error['name'];
			if ( $error['card'] !== '' && $error['card'] !== $label ) {
				$label = $error['card'] . ' / ' . $label;
			}
			$lines[] = $label . ': ' . $error['message'];
		}

		return implode( '; ', $lines );
	}

	private static function error( array $field, $code, array $replace = array() ) {
		return array(
			'name'    => (string) ( $field['name'] ?? '' ),
			'code'    => $code,
			'message' => self::message( $code, $replace ),
			'card'    => (string) ( $field['card'] ?? '' ),
			'label'   => (string) ( $field['label'] ?? '' ),
		);
	}

	/** Поле отправится с формой и видно (eslUnlIsActive) */
	private static function isActive( array $field ) {
		return empty( $field['disabled'] ) && empty( $field['hidden'] ) && empty( $field['readonly'] )
			&& ! in_array( $field['type'], array( 'hidden', 'button', 'submit' ), true )
			&& ! in_array( $field['name'], array( 'tabs', 'tabLabel' ), true );
	}

	/**
	 * Ошибка поля — [код, замены] или null (eslUnlCheckField).
	 *
	 * @param array $field
	 * @param array $byName первое поле с таким именем (как form.elements)
	 * @return array|null
	 */
	private static function checkField( array $field, array $byName ) {
		$name  = $field['name'];
		$type  = $field['type'];
		$value = self::jsTrim( $field['value'] );

		if ( $type === 'checkbox' || $type === 'radio' ) {
			return null;
		}

		$required = in_array( $name, self::REQUIRED, true );
		if ( in_array( $name, self::REQUIRED_ON_PICKUP, true ) ) {
			$pickUp   = $byName['pick_up'] ?? null;
			$required = $pickUp !== null && $pickUp['value'] === '1';
		}
		if ( $value === '' ) {
			return $required ? array( 'REQUIRED' ) : null;
		}

		// Места: products[N][поле]
		if ( preg_match( '/^products\[\d+\]\[(\w+)\]$/', $name, $place ) ) {
			if ( $place[1] === 'quantity' ) {
				return preg_match( '/^\d+$/', $value ) && (int) $value >= 1 ? null : array( 'QUANTITY' );
			}
			if ( in_array( $place[1], array( 'price', 'weight', 'width', 'length', 'height' ), true ) ) {
				return self::isNumber( $value ) ? null : array( 'NUMBER' );
			}
			return null;
		}

		if ( preg_match( '/(^|[-\[])phone\]?$/', $name ) ) {
			$digits = strlen( preg_replace( '/\D+/', '', $value ) );
			return preg_match( '/^[\d\s()+\-]+$/u', $value ) && $digits >= 10 && $digits <= 15 ? null : array( 'PHONE' );
		}
		if ( preg_match( '/(^|[-\[])email\]?$/', $name ) ) {
			return preg_match( '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u', $value ) ? null : array( 'EMAIL' );
		}
		if ( preg_match( '/\[inn\]$/', $name ) ) {
			return preg_match( '/^(\d{10}|\d{12})$/', $value ) ? null : array( 'INN' );
		}
		if ( preg_match( '/\[kpp\]$/', $name ) ) {
			return preg_match( '/^\d{4}[\dA-Z]{2}\d{3}$/', $value ) ? null : array( 'KPP' );
		}
		if ( preg_match( '/\[unp\]$/', $name ) ) {
			return preg_match( '/^\d{9}$/', $value ) ? null : array( 'UNP' );
		}
		if ( preg_match( '/\[bin\]$/', $name ) ) {
			return preg_match( '/^\d{12}$/', $value ) ? null : array( 'BIN' );
		}
		if ( $name === 'delivery[location_to][address][index]' ) {
			return preg_match( '/^\d{6}$/', $value ) ? null : array( 'INDEX' );
		}
		if ( $name === 'delivery-location_to-city_fias' ) {
			return preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value ) ? null : array( 'FIAS' );
		}

		// Паспорт РФ: серия — 4 цифры, номер — 6 (пробелы допускаются). Для других документов
		// формат не проверяем.
		if ( preg_match( '/^(.+)\[(passport_series|series|passport_number|number)\]$/', $name, $passport ) ) {
			$docType = $byName[ $passport[1] . '[document_type]' ] ?? null;
			if ( $docType === null || ! in_array( $docType['value'], self::RF_PASSPORT_TYPES, true ) ) {
				return null;
			}
			$isSeries = $passport[2] === 'passport_series' || $passport[2] === 'series';
			$digits   = strlen( preg_replace( '/\D+/', '', $value ) );
			return preg_match( '/^[\d\s]+$/u', $value ) && $digits === ( $isSeries ? 4 : 6 )
				? null : array( $isSeries ? 'PASSPORT_SERIES' : 'PASSPORT_NUMBER' );
		}

		// Дата передачи/забора груза не в прошлом; даты выдачи документа и рождения — не в будущем.
		// «Сегодня» — по часовому поясу сайта (браузер менеджера тоже живёт в нём).
		if ( $type === 'date' ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
				return array( 'DATE' );
			}
			$today = wp_date( 'Y-m-d' );
			if ( preg_match( '/\[produce_date\]$|\[pick_up_data\]\[date\]$/', $name ) && $value < $today ) {
				return array( 'DATE_PAST' );
			}
			if ( preg_match( '/\[(passport_date_of_issue|passport_date_of_birth)\]$|^sender\[identity\]\[date\]$/', $name ) && $value > $today ) {
				return array( 'DATE_FUTURE' );
			}
			return null;
		}

		// Интервал забора: «до» позже «с»
		if ( $type === 'time' && preg_match( '/\[time_to\]$/', $name ) ) {
			$from      = $byName[ preg_replace( '/\[time_to\]$/', '[time_from]', $name ) ] ?? null;
			$fromValue = $from !== null && $from['type'] === 'time' ? (string) $from['value'] : '';
			return $fromValue !== '' && strcmp( $value, $fromValue ) <= 0 ? array( 'TIME_RANGE' ) : null;
		}

		if ( $name === 'order[combine_places][dimensions]' ) {
			return self::isDimensions( $value ) ? null : array( 'DIMENSIONS' );
		}
		if ( $name === 'order[combine_places][weight]' ) {
			return self::isNumber( $value ) && (float) str_replace( ',', '.', $value ) > 0 ? null : array( 'WEIGHT' );
		}
		if ( $name === 'delivery[delivery-custom-cost]' ) {
			return self::isNumber( $value ) ? null : array( 'NUMBER' );
		}

		// Количество доп. услуги
		if ( strpos( $name, 'complement[' ) === 0 && $type === 'number' ) {
			$max = (string) ( $field['max'] ?? '' );
			if ( ! preg_match( '/^\d+$/', $value ) ) {
				return array( 'INTEGER' );
			}
			if ( $max !== '' && (int) $value > (int) $max ) {
				return array( 'MAX', array( '#MAX#' => $max ) );
			}
			return null;
		}

		return null;
	}

	/**
	 * То, что в браузере проверяет сама форма (checkValidity): required и pattern.
	 * Значение не обрезается — как у браузера.
	 */
	private static function checkNative( array $field ) {
		if ( in_array( $field['type'], array( 'checkbox', 'radio' ), true ) ) {
			return ! empty( $field['required'] ) && empty( $field['checked'] ) ? array( 'REQUIRED' ) : null;
		}
		$value = (string) $field['value'];
		if ( $value === '' ) {
			return ! empty( $field['required'] ) ? array( 'REQUIRED' ) : null;
		}
		$pattern = (string) ( $field['pattern'] ?? '' );
		if ( $pattern !== '' && in_array( $field['type'], array( 'text', 'tel', 'email', 'url', 'search', 'password' ), true ) ) {
			// Браузер сверяет всё значение целиком: ^(?:pattern)$, флаг v (юникод)
			$re = '/^(?:' . str_replace( '/', '\/', $pattern ) . ')$/u';
			$ok = @preg_match( $re, $value ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- неверный pattern браузер игнорирует, так же и здесь
			if ( $ok === 0 ) {
				return array( 'PATTERN' );
			}
		}

		return null;
	}

	private static function isNumber( $value ) {
		return (bool) preg_match( '/^\d+([.,]\d+)?$/', $value );
	}

	/** Три положительных числа через «*», «x», «х» или знак умножения (как eslUnlIsDimensions) */
	private static function isDimensions( $value ) {
		$parts = preg_split( '/\s*[*xхXХ\x{00D7}]\s*/u', $value );
		if ( count( $parts ) !== 3 ) {
			return false;
		}
		foreach ( $parts as $part ) {
			$part = preg_replace( '/,/', '.', $part, 1 );
			if ( ! preg_match( '/^\d+(\.\d+)?$/', $part ) || (float) $part <= 0 ) {
				return false;
			}
		}

		return true;
	}

	/** String.prototype.trim(): кроме ASCII-пробелов убирает и юникодные (неразрывный и т.п.) */
	private static function jsTrim( $value ) {
		return preg_replace( '/^[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+|[\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+$/u', '', (string) $value );
	}

	/** Тексты — как ESL_UNL_MESSAGES в settings_unloading.js */
	private static function message( $code, array $replace ) {
		$messages = array(
			'REQUIRED'        => __( 'заполните поле', 'eshoplogisticru' ),
			'PHONE'           => __( 'телефон должен содержать от 10 до 15 цифр (допустимы +, пробелы, скобки и дефис)', 'eshoplogisticru' ),
			'EMAIL'           => __( 'неверный формат e-mail', 'eshoplogisticru' ),
			'INN'             => __( 'ИНН - 10 цифр (организация) или 12 цифр (ИП, физлицо)', 'eshoplogisticru' ),
			'KPP'             => __( 'КПП - 9 символов', 'eshoplogisticru' ),
			'UNP'             => __( 'УНП - 9 цифр', 'eshoplogisticru' ),
			'BIN'             => __( 'БИН - 12 цифр', 'eshoplogisticru' ),
			'INDEX'           => __( 'индекс - 6 цифр', 'eshoplogisticru' ),
			'FIAS'            => __( 'код ФИАС в формате xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', 'eshoplogisticru' ),
			'PASSPORT_SERIES' => __( 'серия паспорта РФ - 4 цифры', 'eshoplogisticru' ),
			'PASSPORT_NUMBER' => __( 'номер паспорта РФ - 6 цифр', 'eshoplogisticru' ),
			'DATE'            => __( 'неверная дата', 'eshoplogisticru' ),
			'DATE_PAST'       => __( 'дата не может быть в прошлом', 'eshoplogisticru' ),
			'DATE_FUTURE'     => __( 'дата не может быть в будущем', 'eshoplogisticru' ),
			'TIME_RANGE'      => __( 'время окончания должно быть позже времени начала', 'eshoplogisticru' ),
			'DIMENSIONS'      => __( 'габариты в формате Д*Ш*В, сантиметры, например 30*20*10', 'eshoplogisticru' ),
			'WEIGHT'          => __( 'вес - положительное число', 'eshoplogisticru' ),
			'NUMBER'          => __( 'введите неотрицательное число', 'eshoplogisticru' ),
			'QUANTITY'        => __( 'количество - целое число не меньше 1', 'eshoplogisticru' ),
			'INTEGER'         => __( 'введите целое неотрицательное число', 'eshoplogisticru' ),
			'MAX'             => __( 'не больше #MAX#', 'eshoplogisticru' ),
			'PATTERN'         => __( 'значение не в том формате, который требует поле', 'eshoplogisticru' ),
			'COUNTERAGENT'    => __( 'укажите наименование или ИНН организации-отправителя', 'eshoplogisticru' ),
		);

		return strtr( $messages[ $code ] ?? $code, $replace );
	}
}
