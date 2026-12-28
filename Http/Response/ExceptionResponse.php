<?php

namespace eshoplogistic\WCEshopLogistic\Http\Response;

use eshoplogistic\WCEshopLogistic\Contracts\ApiResponseInterface;
use eshoplogistic\WCEshopLogistic\Exceptions\ApiServiceException;

if ( ! defined('ABSPATH') ) {
    exit;
}

class ExceptionResponse implements ApiResponseInterface, \JsonSerializable
{
    /**
     * @var ApiServiceException
     */
    private $exception;

    /**
     * @param ApiServiceException $exception
     */
    public function __construct( $exception )
    {
        $this->exception = $exception;
    }

    /**
     * @return bool
     */
    public function hasErrors()
    {
        return true;
    }

    /**
     * Сетевой сбой (таймаут, DNS, разрыв соединения) - данных ответа нет. Метод нужен тем же
     * вызывающим местам, что и у CollectionResponse/ErrorResponse ($result->data()): без него
     * сбой сети на расчёте (Classes/Shipping/Base.php) или на follow-up get после выгрузки
     * (Modules/UnloadingOrder.php) заканчивался фатальной ошибкой "Call to undefined method".
     *
     * @return array
     */
    public function data(): array
    {
        return [];
    }

    // Без типа возврата: «mixed» появился в PHP 8.0, а плагин поддерживает PHP 7.4 (Requires PHP),
    // где «: mixed» означает класс mixed и ответ-массив падает с TypeError. Атрибут убирает
    // Deprecated о «tentative return type» в PHP 8.1+, в PHP 7.4 это просто комментарий.
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return [
            'success' => false,
            'data' => [
                'exception' => $this->exception->getMessage()
            ]
        ];
    }
}