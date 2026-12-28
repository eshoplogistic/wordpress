<?php

namespace eshoplogistic\WCEshopLogistic\Http\Response;

use eshoplogistic\WCEshopLogistic\Contracts\ApiResponseInterface;

if ( ! defined('ABSPATH') ) {
    exit;
}

class ErrorResponse implements ApiResponseInterface, \JsonSerializable
{
    /**
     * @var array
     */
    public $errors;

    /**
     * @var array
     */
    private $messages;

    /**
     * @var string
     */
	private $status;

    /**
     * @param array $response
     */
    public function __construct( $response )
    {
		$this->errors = $response['errors'] ?? '';
		$this->messages = $response['http_status_message'] ?? '';
		$this->status = $response['http_status'] ?? '';
    }

    /**
     * @return bool
     */
    public function hasErrors()
    {
        return true;
    }

	/**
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
                'errors' => $this->errors,
                'messages' => $this->messages,
                'status' => $this->status
            ]
        ];
    }
}