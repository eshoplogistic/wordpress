<?php

namespace eshoplogistic\WCEshopLogistic\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Общая проверка габаритов объединённого места в форме и на сервере. */
class PlaceDimensions
{
    const PATTERN = '(?=0*[1-9]|0*\\.[0-9]*[1-9])[0-9]+(?:\\.[0-9]+)?(?:\\*(?=0*[1-9]|0*\\.[0-9]*[1-9])[0-9]+(?:\\.[0-9]+)?){2}';
    const MESSAGE = 'Укажите габариты в сантиметрах: три положительных числа через *, например 20*30*30 или 5.5*10*15.';

    public static function validate($value)
    {
        // Пустое значение сохраняет существующее поведение автоматического подбора габаритов.
        if (!is_string($value) || ($value !== '' && !preg_match('~\\A' . self::PATTERN . '\\z~D', $value))) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed plain-text constant with no user input; callers escape HTML output or return JSON.
            throw new \InvalidArgumentException(self::MESSAGE);
        }
        if ($value !== '') {
            foreach (explode('*', $value) as $dimension) {
                if (!is_finite((float) $dimension) || (float) $dimension <= 0) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed plain-text constant with no user input; callers escape HTML output or return JSON.
                    throw new \InvalidArgumentException(self::MESSAGE);
                }
            }
        }
        return $value;
    }

    public static function isSettingsKey($key)
    {
        return preg_match('/^(?:default-stt-dimensions-|combine-places-dimensions-)/', $key) === 1;
    }
}
