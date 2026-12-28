<?php

namespace eshoplogistic\WCEshopLogistic\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Выбранный ПВЗ, в отличие от расчёта тарифа data.terminal. */
class SelectedTerminal
{
    public static function fromText($text)
    {
        if (!is_string($text) || !preg_match('/^(.*?)\s*Код пункта:\s*(\S+)\s*$/us', $text, $parts)) {
            return null;
        }
        $address = preg_replace('/^(?:Пункт выдачи|ПВЗ):\s*/u', '', trim($parts[1]));
        $address = rtrim($address, " \t\n\r\0\x0B.,");
        return $address !== '' ? ['code' => $parts[2], 'address' => $address] : null;
    }

    public static function exportAddress(array $data)
    {
        $terminal = $data['selected_terminal'] ?? null;
        if (!is_array($terminal) || !is_scalar($terminal['code'] ?? null) || !is_string($terminal['address'] ?? null)) {
            return null;
        }
        $code = trim((string) $terminal['code']);
        $address = trim($terminal['address']);
        return $code !== '' && $address !== '' ? ['terminal' => $code, 'terminal_address' => $address] : null;
    }
}
